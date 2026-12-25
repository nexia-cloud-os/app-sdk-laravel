#!/usr/bin/env php
<?php

declare(strict_types=1);

$packageRoot = dirname(__DIR__);
$manifestPath = $packageRoot.'/contract/retired-symbols.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
$roots = array_slice($argv, 1);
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

// Only SDK-typed receivers are relevant. A provider or local model may still implement search() or resolve().
function retiredReferenceReads(string $code, array $methods): array
{
    if (stripos($code, 'ResourceReference') === false) {
        return [];
    }
    $types = [];
    foreach (['Contracts\\ResourceReferences', 'Contracts\\ResourceReferenceQueries', 'TransportResourceReferences'] as $type) {
        $name = 'Nexia\\ResourceReference\\'.$type;
        $types[] = preg_quote('\\'.$name, '~');
        if (preg_match('~\buse\s+\\\\?'.preg_quote($name, '~').'(?:\s+as\s+(\w+))?\s*;~i', $code, $use)) {
            $types[] = $use[1] ?? basename(str_replace('\\', '/', $type));
        }
    }
    $type = '(?<![\w\\\\])(?:'.implode('|', $types).')';
    $service = '(?:\bapp|\bresolve|app\(\)\s*->\s*make)\s*\(\s*'.$type.'\s*::\s*class\s*\)';
    $reads = [];
    foreach (preg_split('~\b(?:class|trait)\s+\w+~', $code) as $class) {
        preg_match_all('~\b(?:public|protected|private)\s+(?:readonly\s+)?\??'.$type.'\s+\$(\w+)~i', $class, $fields);
        $receivers = [$service];
        foreach (array_unique($fields[1]) as $property) {
            $receivers[] = '\$this\s*->\s*'.$property;
        }
        foreach (preg_split('~\bfunction\s+\w+\s*\(~', $class) as $scope) {
            preg_match_all('~'.$type.'\s+\$(\w+)~i', $scope, $typed);
            preg_match_all('~\$(\w+)\s*=\s*'.$service.'~i', $scope, $resolved);
            $local = $receivers;
            foreach (array_unique([...$typed[1], ...$resolved[1]]) as $variable) {
                $local[] = '\$'.$variable;
            }
            $call = '~(?:'.implode('|', $local).')\s*\??->\s*('.implode('|', $methods).')\s*\(~i';
            preg_match_all($call, $scope, $calls);
            array_push($reads, ...$calls[1]);
        }
    }

    return array_unique($reads);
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
        preg_match_all('~^\h*(?:import|export)\s*(?:type\s+)?(?:\{([^{}]*)\}|\*\s+as\s+([\w$]+))\s*from\s*["\']@nexia/sdk(?:/host)?["\']~m', $source, $imports, PREG_SET_ORDER);
        foreach ($imports as $import) {
            if (isset($import[2])) {
                preg_match_all('~(?<![\w$])'.preg_quote($import[2], '~').'\s*\.\s*([\w$]+)~', $source, $uses);
                $names = $uses[1];
            } else {
                $names = array_map(static fn (string $item): string => preg_split('/\s+as\s+/', preg_replace('/^type\s+/', '', trim($item)))[0], explode(',', $import[1]));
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
        foreach (token_get_all($contents) as $token) {
            $phpCode .= is_array($token)
                ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true) ? ' ' : $token[1])
                : $token;
        }
    }

    if ($extension === 'php') {
        foreach (retiredReferenceReads($phpCode, $manifest['referenceReads']) as $method) {
            $violations[] = $file.': retired SDK reference read '.$method.'() — use ResourceReferenceQueries::query() or queryBatch()';
        }
    }

    $symbols = $extension === 'php' ? ($manifest['php'] ?? []) : ($manifest['frontend'] ?? []);
    foreach ($symbols as $symbol) {
        if (! is_string($symbol) || $symbol === '') {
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
