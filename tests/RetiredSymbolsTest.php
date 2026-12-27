<?php

declare(strict_types=1);

$manifest = json_decode((string) file_get_contents(__DIR__.'/../contract/retired-symbols.json'), true, flags: JSON_THROW_ON_ERROR);
require_once __DIR__.'/../vendor/autoload.php';
assert($manifest['sdkMajor'] === 2);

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
    if (class_exists($name) || interface_exists($name) || trait_exists($name) || enum_exists($name)) {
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
        ['<?php use Nexia\Testing\Contracts\{ContributionTestHost as Host};', 1],
        ['<?php use Local\ContributionTestHost;', 0],
        ['<?php use Nexia\AppRuntime\AbstractPackageAppManifest as Base; class M extends Base { public function tenantFilamentResources() {} }', 1],
        ['<?php use Local\AbstractPackageAppManifest; class M extends AbstractPackageAppManifest { public function tenantFilamentResources() {} }', 0],
        ['<?php use Nexia\AppRuntime\Contracts\AppManifest; function load(AppManifest $m) { $m->tenantFilamentResources(); }', 1],
        ['<?php use Nexia\Identity\Contracts\ActorDirectory as Users; function f(Users $users) { $users->existsByKey(2); }', 1],
        ['<?php app(\Nexia\Organization\Contracts\OrganizationDirectory::class)->requireLegalEntityByKey(1);', 1],
        ['<?php use Nexia\Laravel\Directory\LegalEntity; function f(LegalEntity $entity) { $entity->hierarchyRevision(); }', 1],
        ['<?php use Local\LegalEntity; function f(LegalEntity $entity) { $entity->hierarchyRevision(); }', 0],
        ['<?php use Nexia\Laravel\Identity\Contracts\PartyDirectory; class A { function __construct(private PartyDirectory $p) {} function read() { $this->p->exists("x"); }}', 1],
        ['<?php use Nexia\Laravel\Identity\Contracts\PartyDirectory; function f(PartyDirectory $p, $q) { $p->findByPublicId("x"); $q->exists(); }', 1],
        ['<?php use Nexia\Identity\Contracts\{Actor, ActorDirectory as A};', 1],
        ['<?php $type = "Nexia\Identity\Contracts\ActorDirectory";', 1],
        ['<?php use Nexia\Laravel\Directory\Internal\ActorSource;', 1],
        ['<?php use Nexia\Laravel\{Directory\Internal\DirectoryHost};', 1],
        ['<?php use Nexia\Organization\{Contracts\OrganizationDirectory as D}; app(D::class);', 1],
        ['<?php use Nexia\{Identity\Contracts as Id, Organization\Contracts\LegalEntity}; app(Id\ActorDirectory::class);', 1],
        ['<?php use Nexia\Laravel\{Directory\Party, Directory\User};', 0],
        ['<?php use Nexia\Laravel\Directory\Party;', 0],
        ['<?php use Nexia\Identity\Contracts as Id; app(Id\ActorDirectory::class);', 1],
        ['<?php use Nexia\Laravel\Directory as Models; app(Models\Internal\PartySource::class);', 1],
        ['<?php use Nexia\Laravel\Directory as Models; Models\Party::find(1);', 0],
        ['<?php use Local\ActorDirectory; function f(ActorDirectory $d) { $d->existsByKey(1); }', 0],
        [$imports.'class Reader { function __construct(private readonly ResourceReferences $refs) {} function read() { $this->refs->resolve("x"); }}', 1],
        [$imports.'$refs = app(ResourceReferences::class); $refs?->searchPage("x");', 1],
        [$imports.'$this->refs = app(ResourceReferences::class); $this->refs->resolve("x");', 1],
        [$imports.'$this->refs = app(ResourceReferences::class); $this->other->resolve("x");', 0],
        [$imports.'$r = Mockery::mock(ResourceReferences::class); $r->expects()->resolveMany($ids);', 1],
        [$imports.'$r = Mockery::mock(ResourceReferences::class); $r->allows()->authorized("a", $ctx);', 0],
        [$imports.'function read(ResourceReferences $r) { $r?->{"searchPage"}("q"); }', 1],
        [$imports.'function read(ResourceReferences $r) { $r->{"authorized"}("a", $ctx); }', 0],
        [$imports.'function read(ResourceReferences $r) { $other->{"searchPage"}("q"); }', 0],
        [$imports.'$r = Mockery::mock(ResourceReferences::class); $r->shouldReceive("searchPage")->once();', 1],
        [$imports.'$r = $this->createMock(ResourceReferences::class); $r->method(\'resolveMany\');', 1],
        [$imports.'$r = $this->createStub(ResourceReferences::class); $r->method("authorized");', 0],
        [$imports.'$r = $this->createMock(ResourceReferences::class); $r->expects($this->once())->method("resolve");', 1],
        [$imports.'$r = Mockery::mock(ResourceReferences::class); $other->shouldReceive("searchPage");', 0],
        [$imports.'$r = Mockery::mock(ResourceReferences::class); $r->shouldReceive("authorized")->andReturn("resolve");', 0],
        ['<?php use Nexia\ResourceReference\Contracts\ResourceReferenceSelections; $r = $this->createMock(ResourceReferenceSelections::class); $r->method("resolve");', 0],
        [$imports.'function helper(ResourceReferences $r) {}'.PHP_EOL.'test("other", function () { $r = $this->createMock(Local::class); $r->method("resolve"); });', 0],
        ['<?php $refs = $this->createMock(\Nexia\Testing\ReferenceQueryFixture::class); $fn = fn () => $refs->resolve("id");', 1],
        ['<?php use Nexia\Testing\BatchedReferenceQueryFixture as Batch; $r = Mockery::mock(Batch::class); $r->shouldReceive("searchPage");', 1],
        ['<?php use Nexia\Testing\ReferenceQueryFixture; $r = $this->createMock(ReferenceQueryFixture::class); $r->record("id");', 0],
        [$imports.'app(ResourceReferences::class)->resolveMany($ids);', 1],
        ['<?php use Nexia\ResourceReference\Contracts\ResourceReferenceQueries as Reads; function read(Reads $r) { $r->search("x"); }', 1],
        ['<?php function read(\Nexia\ResourceReference\Contracts\ResourceReferences $r) { $r->searchBatch([]); }', 1],
        [$imports.'function check(ResourceReferences $r) { $r->authorized(); $r->hasProvider(); } function other($r) { $r->search(); }', 0],
        [$imports.'app(ResourceReferences::class)->authorized(); // app(ResourceReferences::class)->resolve()', 0],
        ['<?php use Local\ResourceReferences; function local(ResourceReferences $r) { $r->resolve(); }', 0],
        ['<?php use Nexia\ResourceReference\Contracts\ResourceReferenceQueries; function read(ResourceReferenceQueries $r) { $r->query("x")->search("x")->get(); }', 0],
        ['import type { NxAvatarProps } from "@nexia/sdk"', 1],
        ['import type { NxAvatarProps } from "@nexia/sdk/host"', 0],
        ['import { FavoriteButton } from "@nexia/sdk"', 1],
        ['import * as Host from "@nexia/sdk/host"; Host.signatureCapabilityIdentity()', 1],
        ['import { NxFoundationItemEditor as OldEditor } from "@nexia/sdk/host"', 1],
        ['import type { FoundationFinanceEditHandle } from "@nexia/sdk/host"', 1],
        ['import { NxFoundationRecord as NxFoundationItemEditor } from "@nexia/sdk/host"', 0],
        ['import type { ResourceRef as Ref } from "@nexia/sdk"', 1],
        ['import type { WorkTabRef as ResourceRef } from "@nexia/sdk"', 0],
        ['export { allowsManualAppFallback } from "@nexia/sdk"', 1],
        ['type P = import("@nexia/sdk/host").NxColumnPickerProps;', 1],
        ['type P = import("@nexia/sdk").NxColumnPickerProps;', 0],
        ['type P = import("@nexia/sdk").NxPaginationProps;', 1],
        ['import type { NxOverviewBandProps } from "@nexia/sdk";', 1],
        ['vi.mock("@nexia/sdk/host", () => ({ ResourceInspectorStackProvider: () => null }));', 1],
        ['vi.mock("@nexia/sdk/host", () => ({ chartCategoricalColor: vi.fn() }));', 1],
        ['vi.mock("@nexia/sdk", () => ({ chartCategoricalColor: vi.fn() }));', 0],
        ['vi.mock("@nexia/sdk/host", () => ({'.PHP_EOL.'  sample: () => { const x = fn({});'.PHP_EOL.'  }, chartCategoricalColor: vi.fn(),'.PHP_EOL.'}));', 1],
        ['vi.mock("@nexia/sdk/host", async original => ({ ...await original<typeof import("@nexia/sdk")>() }));', 1],
        ['vi.mock("@nexia/sdk/host", () => ({}));'.PHP_EOL.'const local = { ResourceInspectorStackHost: true };', 0],
        ['vi.mock("@nexia/sdk/host", async (original) => ({ ...await original<typeof import("@nexia/sdk")>() }));', 1],
        ['vi.mock("@nexia/sdk/host", async (original) => ({ ...await original<typeof import("@nexia/sdk/host")>() }));', 0],
        ['import type { NxButtonProps } from "@nexia/sdk/host"; export const components = { ResourceInspectorStackHost: () => null };', 1],
        ['import type { NxButtonProps } from "@nexia/sdk/host"; const local = { ResourceInspectorStackHost: true };', 0],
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
        $process = proc_open([PHP_BINARY, __DIR__.'/../bin/check-retired-symbols.php', '--app', $fixture], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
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
