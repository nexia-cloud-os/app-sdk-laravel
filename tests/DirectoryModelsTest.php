<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager;
use Nexia\Laravel\Directory\LegalEntity;
use Nexia\Laravel\Directory\OperatingUnit;
use Nexia\Laravel\Directory\Party;
use Nexia\Laravel\Directory\Site;
use Nexia\Laravel\Directory\User;

require dirname(__DIR__).'/vendor/autoload.php';

$database = new Manager;
$database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$database->bootEloquent();
$db = $database->getConnection();
$db->statement("ATTACH DATABASE ':memory:' AS public");
// Writable tables deliberately avoid relying on a view or a SQL permission error.
$db->statement('CREATE TABLE public.nexia_directory_parties (key INTEGER PRIMARY KEY, public_id TEXT, deleted_at TEXT)');
$db->statement("INSERT INTO public.nexia_directory_parties VALUES (1, 'party-1', NULL), (2, 'party-2', '2025-01-01')");
$db->statement('CREATE TABLE public.nexia_directory_legal_entities (key INTEGER PRIMARY KEY, public_id TEXT, party_public_id TEXT, active INTEGER)');
$db->statement("INSERT INTO public.nexia_directory_legal_entities VALUES (1, 'a', 'party-1', 1), (2, 'b', NULL, 1), (3, 'c', NULL, 0)");

$entity = LegalEntity::with('party')->active()->findOrFail(1);
assert($entity->party->public_id === 'party-1');
assert(Party::find(2) === null && Party::withTrashed()->findOrFail(2)->trashed());
assert(LegalEntity::active()->whereKey([1, 3])->pluck('public_id', 'key')->all() === [1 => 'a']);
assert(LegalEntity::active()->whereKey([])->count() === 0);

$reject = static function (Closure $write): void {
    try {
        $write();
        throw new RuntimeException('A directory write was accepted.');
    } catch (LogicException $exception) {
        assert($exception->getMessage() === 'Directory models are read-only.');
    }
};
$entity->public_id = 'changed';
$reject(fn () => $entity->saveQuietly());
$reject(fn () => $entity->delete());
$reject(fn () => Party::findOrFail(1)->delete());
$reject(fn () => Party::withTrashed()->whereKey(2)->restore());
$reject(fn () => LegalEntity::query()->increment('active'));
$reject(fn () => LegalEntity::query()->upsert([['key' => 1, 'active' => 0]], ['key']));
$reject(fn () => LegalEntity::query()->toBase()->truncate());
foreach ([LegalEntity::class, OperatingUnit::class, User::class, Party::class, Site::class] as $model) {
    $reject(fn () => $model::query()->insert(['key' => 4]));
    $reject(fn () => $model::query()->whereKey(1)->update(['public_id' => 'changed']));
    $reject(fn () => $model::query()->whereKey(1)->delete());
}
assert(LegalEntity::count() === 3 && LegalEntity::findOrFail(1)->public_id === 'a');
assert(Party::count() === 1 && Party::withTrashed()->count() === 2);
$db->statement('CREATE TABLE app_owned (id INTEGER PRIMARY KEY)');
assert($db->table('app_owned')->insert(['id' => 1]));

// A local App can have tables named like Core's. They must never expand the supplied targets.
$container = Illuminate\Container\Container::getInstance();
$container->instance('db', $database->getDatabaseManager());
$container->instance('db.schema', $db->getSchemaBuilder());
Illuminate\Support\Facades\Facade::setFacadeApplication($container);
foreach (['legal_entities', 'operating_units'] as $table) {
    $db->statement("CREATE TABLE {$table} (id INTEGER, display_label TEXT, deleted_at TEXT)");
    $db->table($table)->insert(['id' => 2, 'display_label' => 'outside']);
}
$organizations = new class
{
    public function legalEntityPublicIdsByKeys(array $keys): array
    {
        return array_intersect_key([1 => 'allowed', 2 => 'outside'], array_flip($keys));
    }

    public function operatingUnitPublicIdsByKeys(array $keys): array
    {
        return $this->legalEntityPublicIdsByKeys($keys);
    }

    public function findLegalEntitiesByKeys(array $keys): array
    {
        return in_array(1, $keys, true) ? [new class
        {
            public function key(): int { return 1; }
            public function displayLabel(): string { return 'authorized'; }
        }] : [];
    }

    public function findOperatingUnitsByKeys(array $keys): array
    {
        return $this->findLegalEntitiesByKeys($keys);
    }
};
$unused = static fn () => throw new LogicException('Unexpected host lookup');
$host = new Nexia\Laravel\Directory\Internal\DirectoryHost(
    $unused, static fn () => $organizations, $unused, $unused, $unused, $unused,
);
Nexia\Laravel\ResourceComposition\OrganizationReferenceProjection::installDirectoryHost($host);
$db->enableQueryLog();
foreach (['legalEntity', 'operatingUnit', 'legalEntityLabel', 'operatingUnitLabel'] as $method) {
    $project = static fn (array $targets) => Nexia\Laravel\ResourceComposition\OrganizationReferenceProjection::$method(
        LegalEntity::query(), 'key', $targets,
    )->getBindings();
    assert($project([]) === []);
    $target = ['legal_entity_id' => 1, 'operating_unit_id' => 1];
    assert($project([$target, $target]) === [1, str_ends_with($method, 'Label') ? 'authorized' : 'allowed']);
}
assert($db->getQueryLog() === []);

try {
    Nexia\Testing\DirectoryFixture::forTest();
    throw new RuntimeException('A fixture was allowed outside a test application.');
} catch (LogicException $exception) {
    assert($exception->getMessage() === 'Directory fixtures require a standalone test.');
}

$test = new Illuminate\Foundation\Application;
$test->instance('env', 'testing');
$owner = new class implements Nexia\Organization\Contracts\LegalEntity
{
    public function key(): int { return 1; }
    public function publicId(): string { return 'test-owner'; }
    public function displayLabel(): string { return 'Fixture'; }
    public function code(): string { return 'F'; }
    public function partyPublicId(): ?string { return null; }
    public function isActiveOrganization(): bool { return true; }
};
$fixture = Nexia\Testing\DirectoryFixture::forTest()->entity(1, $owner);
assert(Nexia\Testing\DirectoryFixture::forTest() === $fixture);
assert(LegalEntity::active()->sole()->context() === $owner);
assert(LegalEntity::sole()->public_id === 'test-owner');
$reject(fn () => LegalEntity::query()->delete());
try {
    $host->install();
    throw new RuntimeException('The directory host was replaced.');
} catch (LogicException $exception) {
    assert($exception->getMessage() === 'Directory host is already installed.');
}
$fixture->removeEntity(1);
assert(LegalEntity::count() === 0);
Illuminate\Container\Container::setInstance($container);
assert(LegalEntity::findOrFail(1)->public_id === 'a');
