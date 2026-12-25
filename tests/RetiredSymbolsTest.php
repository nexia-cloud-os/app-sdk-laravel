<?php

declare(strict_types=1);

$manifest = json_decode((string) file_get_contents(__DIR__.'/../contract/retired-symbols.json'), true, flags: JSON_THROW_ON_ERROR);
require_once __DIR__.'/../vendor/autoload.php';

foreach ($manifest['referenceReads'] as $method) {
    foreach ([
        \Nexia\ResourceReference\Contracts\ResourceReferences::class,
        \Nexia\ResourceReference\Contracts\ResourceReferenceQueries::class,
        \Nexia\ResourceReference\TransportResourceReferences::class,
    ] as $type) {
        if (method_exists($type, $method)) {
            throw new RuntimeException("Retired reference read is still loadable: $type::$method");
        }
    }
}

$guide = file_get_contents(__DIR__.'/../README.md');
foreach ($manifest['php'] as $name) {
    if (str_contains($name, '::')) {
        [$type, $member] = explode('::', $name, 2);
        if (method_exists($type, $member) || defined($name) || property_exists($type, $member)) {
            throw new RuntimeException("Retired SDK member is still loadable: $name");
        }
        continue;
    }
    if (class_exists($name) || interface_exists($name) || trait_exists($name)) {
        throw new RuntimeException("Retired SDK type is still loadable: $name");
    }
    if (str_starts_with($name, 'Nexia\\ResourceReference\\') && str_contains($guide, basename(str_replace('\\', '/', $name)))) {
        throw new RuntimeException("Retired reference type in SDK guide: $name");
    }
}

$symbol = current(array_filter($manifest['php'], fn ($name) => str_ends_with($name, '\\ResourceActionDescriptor')));
$imports = '<?php use Nexia\ResourceReference\Contracts\ResourceReferences; ';
$temporary = tempnam(sys_get_temp_dir(), 'retired-symbols-');
$fixture = $temporary.'.php';
rename($temporary, $fixture);

try {
    foreach ([
        ["<?php assert(str_contains(\$typescript, 'ResourceActionDescriptor[]'));", 0],
        ["<?php // ResourceActionDescriptor is a frontend type\n", 0],
        ['<?php new ResourceActionDescriptor();', 1],
        ['<?php use '.$symbol.' as Legacy; new Legacy();', 1],
        ["<?php \$type = '".$symbol."';", 1],
        ['<?php new ResourceRef();', 0],
        ['<?php new GroupedResourceReferences();', 1],
        [$imports.'class Reader { function __construct(private readonly ResourceReferences $refs) {} function read() { $this->refs->resolve("x"); }}', 1],
        [$imports.'$refs = app(ResourceReferences::class); $refs?->searchPage("x");', 1],
        [$imports.'app(ResourceReferences::class)->resolveMany($ids);', 1],
        ['<?php use Nexia\ResourceReference\Contracts\ResourceReferenceQueries as Reads; function read(Reads $r) { $r->search("x"); }', 1],
        ['<?php function read(\Nexia\ResourceReference\Contracts\ResourceReferences $r) { $r->searchBatch([]); }', 1],
        [$imports.'function check(ResourceReferences $r) { $r->authorized(); $r->hasProvider(); } function other($r) { $r->search(); }', 0],
        [$imports.'app(ResourceReferences::class)->authorized(); // app(ResourceReferences::class)->resolve()', 0],
        ['<?php use Local\ResourceReferences; function local(ResourceReferences $r) { $r->resolve(); }', 0],
        ['<?php use Nexia\ResourceReference\Contracts\ResourceReferenceQueries; function read(ResourceReferenceQueries $r) { $r->query("x")->search("x")->get(); }', 0],
        ['import { NxFoundationItemEditor as OldEditor } from "@nexia/sdk/host"', 1],
        ['import type { FoundationFinanceEditHandle } from "@nexia/sdk/host"', 1],
        ['import { NxFoundationRecord as NxFoundationItemEditor } from "@nexia/sdk/host"', 0],
        ['import type { ResourceRef as Ref } from "@nexia/sdk"', 1],
        ['import type { WorkTabRef as ResourceRef } from "@nexia/sdk"', 0],
        ['export { allowsManualAppFallback } from "@nexia/sdk"', 1],
        ['import { ResourceInspectorQuery as Query } from "@nexia/sdk/host"', 1],
        ['export type { ResourceInspectorAdapter as Adapter } from "@nexia/sdk"', 1],
        ['import * as host from "@nexia/sdk/host"; host.ResourceInspectorStackHost()', 1],
        ['import.meta.glob("./resources/*/inspector/register-*-inspector.ts"); import.meta.glob("./resources/*/*-resource-contract.ts")', 1],
        ['import { InspectorAction } from "./local"; const inspector = true', 0],
        ['import { ResourceLink as InspectorAction } from "@nexia/sdk/host"', 0],
        ['// import { ResourceInspectorQuery } from "@nexia/sdk/host"', 0],
    ] as [$source, $expected]) {
        if (! str_starts_with($source, '<?php') && str_ends_with($fixture, '.php')) {
            rename($fixture, $temporary.'.tsx');
            $fixture = $temporary.'.tsx';
        }
        file_put_contents($fixture, $source);
        $process = proc_open([PHP_BINARY, __DIR__.'/../bin/check-retired-symbols.php', $fixture], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        assert(is_resource($process));
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        assert(proc_close($process) === $expected, $output);
    }
} finally {
    unlink($fixture);
}

echo "Retired PHP code and frontend string distinction passed.\n";
