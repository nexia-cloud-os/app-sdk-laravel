#!/usr/bin/env php
<?php

declare(strict_types=1);

$packageRoot = dirname(__DIR__);
$manifestPath = $packageRoot.'/contract/retired-symbols.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
$roots = array_slice($argv, 1);
$appSource = ($roots[0] ?? null) === '--app';
if ($appSource) {
    array_shift($roots);
}
if ($roots === []) {
    $roots = [$packageRoot.'/src', $packageRoot.'/tests'];
}

$extensions = ['php', 'ts', 'tsx', 'js', 'jsx'];
$files = [];
foreach ($roots as $root) {
    $path = str_starts_with($root, '/') ? $root : getcwd().'/'.$root;
    if (is_file($path)) {
        $files[] = $path;
        continue;
    }
    if (! is_dir($path)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            static function (SplFileInfo $entry): bool {
                if (! $entry->isDir()) {
                    return true;
                }

                return ! in_array($entry->getFilename(), ['.git', 'vendor', 'node_modules', 'docs', 'contract', 'bin'], true);
            },
        ),
    );
    foreach ($iterator as $entry) {
        if ($entry instanceof SplFileInfo && $entry->isFile()) {
            $files[] = $entry->getPathname();
        }
    }
}

// Match SDK-typed receivers only. Local builders may use the same method names.
function retiredCalls(string $code, array $contracts, array $methods): array
{
    $types = [];
    foreach ($contracts as $name) {
        if (stripos($code, $name) === false) {
            continue;
        }
        $types[] = preg_quote('\\'.$name, '~');
        if (preg_match('~\buse\s+\\\\?'.preg_quote($name, '~').'(?:\s+as\s+(\w+))?\s*;~i', $code, $use)) {
            $types[] = $use[1] ?? basename(str_replace('\\', '/', $name));
        }
    }
    if ($types === []) {
        return [];
    }
    $type = '(?<![\w\\\\])(?:'.implode('|', $types).')';
    $service = '(?:\bapp|\bresolve|\bMockery\s*::\s*mock|\$this\s*->\s*(?:createMock|createStub|mock)|app\(\)\s*->\s*make)\s*\(\s*'.$type.'\s*::\s*class\s*\)';
    $reads = [];
    foreach (preg_split('~\b(?:class|trait)\s+\w+~', $code) as $class) {
        // A removed manifest hook still compiles in a subclass, but the host will never call it.
        if (in_array('tenantFilamentResources', $methods, true)
            && preg_match('~^\s*(?:extends|implements)\s+'.$type.'\b~i', $class)
            && preg_match('~\bfunction\s+tenantFilamentResources\s*\(~i', $class)) {
            $reads[] = 'tenantFilamentResources';
        }
        preg_match_all('~\b(?:public|protected|private)\s+(?:readonly\s+)?\??'.$type.'\s+\$(\w+)~i', $class, $fields);
        preg_match_all('~\$this\s*->\s*(\w+)\s*=\s*'.$service.'\s*;~i', $class, $assigned);
        $receivers = [$service];
        foreach (array_unique([...$fields[1], ...$assigned[1]]) as $property) {
            $receivers[] = '\$this\s*->\s*'.$property;
        }
        // Pest callbacks have independent locals even when they follow a typed helper.
        foreach (preg_split('~\bfunction\s+\w+\s*\(|^\h*(?:test|it|beforeEach|afterEach)\s*\(~m', $class) as $scope) {
            preg_match_all('~'.$type.'\s+\$(\w+)~i', $scope, $typed);
            preg_match_all('~\$(\w+)\s*=\s*'.$service.'~i', $scope, $resolved);
            $local = $receivers;
            foreach (array_unique([...$typed[1], ...$resolved[1]]) as $variable) {
                $local[] = '\$'.$variable;
            }
            $receiver = '(?:'.implode('|', $local).')';
            // Mockery proxies keep the receiver's contract. A query builder does not.
            $call = '~'.$receiver.'\s*\??->\s*(?:(?:expects|allows)\s*\(\s*\)\s*->\s*)?'
                .'('.implode('|', $methods).')\s*\(~i';
            preg_match_all($call, $scope, $calls);
            array_push($reads, ...$calls[1]);
            $expectation = '~'.$receiver.'\s*->\s*(?:expects\s*\((?:[^();]++|\([^();]*\))*\)\s*->\s*)?'
                .'(?:method|shouldReceive|shouldNotReceive|allows|expects)\s*\(\s*"('.implode('|', $methods).')"~i';
            preg_match_all($expectation, $scope, $calls);
            array_push($reads, ...$calls[1]);
        }
    }

    return array_unique($reads);
}

$references = [
    Nexia\ResourceReference\Contracts\ResourceReferences::class,
    Nexia\ResourceReference\Contracts\ResourceReferenceQueries::class,
    Nexia\ResourceReference\TransportResourceReferences::class,
    Nexia\Testing\ReferenceQueryFixture::class,
    Nexia\Testing\BatchedReferenceQueryFixture::class,
];
$retiredMethods = [];
foreach ($manifest['php'] as $symbol) {
    if (str_contains($symbol, '::')) {
        [$contract, $name] = explode('::', $symbol, 2);
        $retiredMethods[$contract][] = $name;
    }
}

$violations = [];
foreach (array_unique($files) as $file) {
    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (! in_array($extension, $extensions, true)) {
        continue;
    }
    $contents = file_get_contents($file);
    if (! is_string($contents)) {
        continue;
    }

    if ($extension !== 'php' && (str_contains($contents, '@nexia/sdk') || stripos($contents, 'inspector') !== false)) {
        // Match SDK bindings only. Local names and PHP ResourceRef remain valid.
        $source = preg_replace('~^\h*(?:/\*.*?\*/|//[^\n]*)~ms', '', $contents);
        preg_match_all('~^\h*(?:import|export)\s*(?:type\s+)?(?:\{([^{}]*)\}|\*\s+as\s+([\w$]+))\s*from\s*["\'](@nexia/sdk(?:/host)?)["\']~m', $source, $imports, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        // Inline TS type queries and test doubles also name public SDK exports.
        preg_match_all('~\bimport\s*\(\s*["\'](@nexia/sdk(?:/host)?)["\']\s*\)\s*\.\s*([\w$]+)~', $source, $inline, PREG_SET_ORDER);
        foreach ($inline as [, $module, $name]) {
            $imports[] = [null, $name, null, $module];
        }
        preg_match_all('~^\h*vi\.(?:mock|doMock)\s*\(\s*["\'](@nexia/sdk(?:/host)?)["\']\s*,([^\n]*?(?=\}\)?\);?\h*$)|.*?(?=^\}\)?\);?|\z))~ms', $source, $mocks, PREG_SET_ORDER);
        if (str_contains($source, '@nexia/sdk/host')
            && preg_match('~\bexport\s+const\s+components\s*=\s*\{(.*?)(?:\};\h*$|\z)~ms', $source, $fixture)) {
            $mocks[] = [null, '@nexia/sdk/host', $fixture[1]];
        }
        foreach ($mocks as [, $module, $body]) {
            if (preg_match('~^\s*async\s*\(?(\w+)\)?\s*=>~', $body, $factory)
                && preg_match('~\b'.$factory[1].'\s*<\s*typeof\s+import\(["\'](@nexia/sdk(?:/host)?)["\']\)~', $body, $original)
                && $original[1] !== $module) {
                $violations[] = $file.': type the original mock module as '.$module;
            }
            preg_match_all('~(?:^|[,{])\s*([\w$]+)\s*:~m', $body, $keys);
            $imports[] = [null, implode(',', $keys[1]), null, $module];
        }
        foreach ($imports as $import) {
            if (isset($import[2])) {
                preg_match_all('~(?<![\w$])'.preg_quote($import[2], '~').'\s*\.\s*([\w$]+)~', $source, $uses);
                $names = $uses[1];
            } else {
                $names = array_map(static fn (string $item): string => preg_split('/\s+as\s+/', preg_replace('/^type\s+/', '', trim($item)))[0], explode(',', $import[1]));
            }
            if (in_array('NxPaginationProps', $names, true)) {
                $violations[] = $file.': NxPaginationProps is internal — derive props from NxPagination';
            }
            $moved = $manifest['movedFrontendImports'][$import[3]] ?? [];
            foreach (array_intersect($names, $moved) as $name) {
                $destination = $import[3] === '@nexia/sdk' ? '@nexia/sdk/host' : '@nexia/sdk';
                $violations[] = $file.': import '.$name.' from '.$destination.' instead of '.$import[3];
            }
            foreach (array_intersect($names, $manifest['frontendImports']) as $name) {
                $violations[] = $file.': retired SDK symbol '.$name;
            }
        }
        if (preg_match('~import\.meta\.glob\(\s*["\'][^"\']*/inspector/register-[^"\']*-inspector\.tsx?["\']~', $source)) {
            $violations[] = $file.': retired Inspector registration glob';
        }
    }

    $phpCode = $contents;
    if ($extension === 'php') {
        $phpCode = '';
        $typeStrings = [];
        foreach (token_get_all($contents) as $token) {
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $typeStrings[] = ltrim(str_replace('\\\\', '\\', substr($token[1], 1, -1)), '\\');
                // Retain explicit method names in braced calls and test expectations only.
                $literal = substr($token[1], 1, -1);
                if (preg_match('/^\w+$/D', $literal)
                    && preg_match('/->\s*(?:\{|(?:method|shouldReceive|shouldNotReceive|allows|expects)\s*\()\s*$/i', substr($phpCode, -128))) {
                    $phpCode .= '"'.$literal.'"';
                    continue;
                }
            }
            $phpCode .= is_array($token)
                ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true) ? ' ' : $token[1])
                : $token;
        }
    }

    if ($extension === 'php') {
        $phpCode = preg_replace('~->\s*\{\s*"(\w+)"\s*\}\s*(?=\()~', '->$1', $phpCode);
        // Normalize PHP group imports at any namespace depth before resolving aliases.
        $phpCode = preg_replace_callback('~\buse\s+((?:\\\\?\w+\\\\)*\w+\\\\)?\s*\{([^{}]+)\}\s*;~i',
            static function (array $group): string {
                $imports = '';
                foreach (explode(',', $group[2]) as $member) {
                    if (trim($member) !== '') {
                        $imports .= 'use '.$group[1].trim($member).'; ';
                    }
                }

                return $imports;
            }, $phpCode);
        $typeUses = $phpCode."\n".implode("\n", preg_grep('/^[a-z0-9_\\\\]+$/iD', $typeStrings));
        // Resolve namespace imports too, e.g. "use Nexia\Identity\Contracts as Id".
        if (preg_match_all('/\buse\s+\\\\?(Nexia(?:\\\\\w+)+)(?:\s+as\s+(\w+))?\s*;/i', $phpCode, $imports, PREG_SET_ORDER)) {
            foreach ($imports as $import) {
                $alias = $import[2] ?? substr($import[1], strrpos($import[1], '\\') + 1);
                if (preg_match_all('/(?<![\w\\\\])'.preg_quote($alias, '/').'((?:\\\\\w+)+)/i', $phpCode, $uses)) {
                    foreach ($uses[1] as $suffix) {
                        $typeUses .= "\n".$import[1].$suffix;
                    }
                }
            }
        }
        if ($appSource && preg_match('/\bNexia\\\\Laravel\\\\Directory\\\\Internal\b/i', $typeUses)) {
            $violations[] = $file.': internal host adapter — use the public directory models';
        }
        if ($appSource && preg_match('/::\s*installDirectoryHost\s*\(/i', $phpCode)) {
            $violations[] = $file.': internal host adapter — Apps cannot install directory bindings';
        }
        foreach (retiredCalls($phpCode, $references, $manifest['referenceReads']) as $method) {
            $violations[] = $file.': retired SDK reference read '.$method.'() — use ResourceReferenceQueries::query() or queryBatch()';
        }
        foreach ($retiredMethods as $contract => $methods) {
            foreach (retiredCalls($phpCode, [$contract], $methods) as $method) {
                $violations[] = $file.': retired SDK method '.$contract.'::'.$method.'()';
            }
        }
    }

    $symbols = $extension === 'php' ? ($manifest['php'] ?? []) : ($manifest['frontend'] ?? []);
    foreach ($symbols as $symbol) {
        if (! is_string($symbol) || $symbol === '') {
            continue;
        }
        if ($extension === 'php' && (str_ends_with($symbol, 'Directory') || in_array($symbol, [
            'Nexia\Laravel\Models\Contracts\HostReferenceResolver', 'Nexia\Organization\Contracts\SiteEligibility', 'Nexia\Testing\Contracts\ContributionTestHost',
        ], true))) {
            // Host compatibility files implement the old interfaces only on pre-2 installations.
            if (! $appSource && in_array(realpath($file), $legacyDirectoryFiles ?? [], true)) {
                continue;
            }
            $parts = explode('\\', $symbol);
            $name = array_pop($parts);
            $prefix = preg_quote(implode('\\', $parts).'\\', '/');
            if (preg_match('/\b'.$prefix.''.$name.'\b/i', $typeUses)) {
                $violations[] = $file.': retired SDK symbol '.$symbol;
            }
            continue;
        }
        $needles = [$symbol];
        if ($extension === 'php') {
            $needles[] = substr($symbol, (int) strrpos($symbol, '\\') + 1);
        }
        foreach (array_unique($needles) as $needle) {
            $matches = $needle === $symbol
                ? str_contains($contents, $needle)
                : preg_match('/(?<![A-Za-z0-9_])'.preg_quote($needle, '/').'(?![A-Za-z0-9_])/', $phpCode) === 1;
            if ($matches) {
                $violations[] = $file.': retired SDK symbol '.$symbol;
                break;
            }
        }
    }
}

if ($violations !== []) {
    fwrite(STDERR, "retired-sdk-symbols: failure\n".implode("\n", $violations)."\n");
    exit(1);
}

fwrite(STDOUT, "retired-sdk-symbols: clean\n");
