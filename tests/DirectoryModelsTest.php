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
$db->statement('CREATE TABLE public.nexia_directory_legal_entities (key INTEGER PRIMARY KEY, public_id TEXT, party_public_id TEXT, active INTEGER, status TEXT)');
$db->statement("INSERT INTO public.nexia_directory_legal_entities VALUES (1, 'a', 'party-1', 1, 'active'), (2, 'b', NULL, 1, 'active'), (3, 'c', NULL, 0, 'inactive')");

$entity = LegalEntity::with('party')->active()->findOrFail(1);
assert($entity->party->public_id === 'party-1');
$db->statement('CREATE TABLE public.nexia_directory_query_users (key INTEGER PRIMARY KEY, party_key INTEGER, deleted_at TEXT)');
$db->statement('INSERT INTO public.nexia_directory_query_users VALUES (4, 1, NULL)');
$db->statement('CREATE TABLE public.nexia_directory_operating_units (key INTEGER PRIMARY KEY, parent_key INTEGER, public_id TEXT)');
$db->statement("INSERT INTO public.nexia_directory_operating_units VALUES (5, NULL, 'unit-5'), (6, 5, 'unit-6')");
$owner = Party::with(['legalEntity', 'user'])->findOrFail(1);
assert($owner->legalEntity->getKey() === 1 && $owner->user->getKey() === 4);
assert(OperatingUnit::with('children')->findOrFail(5)->children->sole()->getKey() === 6);
assert(Party::find(2) === null && Party::withTrashed()->findOrFail(2)->trashed());
assert(LegalEntity::active()->whereKey([1, 3])->pluck('public_id', 'key')->all() === [1 => 'a']);
assert(LegalEntity::active()->whereKey([])->count() === 0);

$reject = static function (Closure $write): void {
    try {
        $write();
        throw new RuntimeException('A directory write was accepted.');
    } catch (LogicException $exception) {
        assert($exception->getMessage() === 'Directory SQL projections are read-only. Use the Eloquent builder or save the model.');
    }
};
try {
    $entity->update(['code' => 'changed']);
    throw new RuntimeException('A directory save without a host was accepted.');
} catch (LogicException $e) {
    assert($e->getMessage() === 'Directory host unavailable.');
}
$reject(fn () => LegalEntity::query()->increment('active'));
$reject(fn () => LegalEntity::query()->upsert([['key' => 1, 'active' => 0]], ['key']));
$reject(fn () => LegalEntity::query()->toBase()->truncate());
foreach ([LegalEntity::class, OperatingUnit::class, User::class, Party::class, Site::class] as $model) {
    $reject(fn () => $model::query()->toBase()->insert(['key' => 4]));
    $reject(fn () => $model::query()->toBase()->whereKey(1)->update(['public_id' => 'changed']));
    $reject(fn () => $model::query()->toBase()->whereKey(1)->delete());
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
$parties = new class
{
    public array $calls = [];

    public array $writes = [];

    public array $expected = [];

    public function saveProfile(string $key, array $input): array
    {
        if (isset($input['records'])) {
            foreach ($input['records'] as $row) {
                $this->saveProfile($key, $row);
            }
            return ['affected' => count($input['records'])];
        }
        $this->expected = $input['expected'] ?? [];
        $id = $input['public_id'] ?? null;
        $revision = $input['revision'] ?? null;
        $attributes = $input['attributes'];
        $this->writes[] = [$key, $id, $revision, $attributes];

        return ['key' => $id === null ? 3 : 1, 'public_id' => $id ?? 'party-3', 'revision' => 'next'] + $attributes;
    }

    public function search($actor, $search, $roles, $types, $page, $perPage): array
    {
        return ['items' => [['public_id' => $page === 101 ? 'party-1' : 'other-'.$page]], 'has_more' => $page < 101];
    }

    public array $batches = [];

    public function activeRoles($actor, array $ids): array
    {
        $this->batches['roles'][] = $ids;

        return in_array('party-1', $ids, true) ? ['party-1' => []] : [];
    }

    public function activeRelationships($actor, array $ids): array
    {
        $this->batches['relationships'][] = $ids;

        return in_array('party-1', $ids, true) ? ['party-1' => []] : [];
    }

    public function details(array $ids): array
    {
        $this->calls[] = $ids;

        return in_array('party-1', $ids, true) ? [['key' => 1, 'public_id' => 'party-1', 'contact_phone' => '123', 'revision' => 'first']] : [];
    }
};
$host = new Nexia\Laravel\Directory\Internal\DirectoryHost(
    $unused, static fn () => $organizations, static fn () => $parties, static fn () => $parties, $unused, $unused, save: $parties->saveProfile(...),
);
Nexia\Laravel\ResourceComposition\OrganizationReferenceProjection::installDirectoryHost($host);
Party::installDirectoryHost($host);
$actor = new class implements Nexia\Identity\Contracts\Actor
{
    public function key(): int { return 1; }
    public function publicId(): string { return 'actor'; }
    public function displayLabel(): string { return 'Actor'; }
    public function partyKey(): ?int { return null; }
    public function isVerified(): bool { return true; }
};
assert(Party::withRoles($actor, ['supplier'])->sole()->public_id === 'party-1');
$firstBatch = array_map(fn ($i) => 'other-'.$i, range(1, 100));
foreach (['roles', 'relationships'] as $method) {
    $results = Party::$method($actor, [...$firstBatch, 'PARTY-1', 'party-1']);
    assert($parties->batches[$method] === [$firstBatch, ['party-1']]);
    assert($results->all() === ['party-1' => []]);
}
assert(Party::details([])->isEmpty());
$profiles = Party::details(['party-1', 'party-1', ...array_map(fn ($i) => 'other-'.$i, range(1, 100))]);
assert(array_map('count', $parties->calls) === [100, 1]);
assert($profiles->keys()->all() === ['party-1']);
$linked = $profiles->get('party-1');
assert($linked->getKey() === 1 && $linked->contact_phone === '123');
$linked->contact_phone = '456';
assert($linked->saveQuietly());
assert($linked->revision === 'next' && ! $linked->isDirty());
assert($linked->save() && count($parties->writes) === 1);
$created = Party::create(['legal_name' => 'Example']);
assert($created->wasRecentlyCreated && $created->getKey() === 3);
assert(Party::withDetails()->findOrFail(1)->update(['contact_phone' => '789']));
assert(Party::findOrFail(1)->update(['legal_name' => 'Updated']));
assert($parties->writes === [
    ['directory.party', 'party-1', 'first', ['contact_phone' => '456']],
    ['directory.party', null, null, ['legal_name' => 'Example']],
    ['directory.party', 'party-1', 'first', ['contact_phone' => '789']],
    ['directory.party', 'party-1', 'first', ['legal_name' => 'Updated']],
]);
assert(Party::count() === 1);
foreach ([LegalEntity::class => 'enterprise.legal_entity', OperatingUnit::class => 'operating_unit.structure', Site::class => 'enterprise.site'] as $class => $key) {
    $class::installDirectoryHost($host);
    $model = $class::create(['code' => 'A']);
    assert($model->update(['code' => 'B']));
    assert(array_slice($parties->writes, -2) === [[$key, null, null, ['code' => 'A']], [$key, 'party-3', 'next', ['code' => 'B']]]);
}
$unit = OperatingUnit::findOrFail(6);
$unit->parent()->dissociate();
assert($unit->save() && $unit->wasChanged('parent_key'));
assert(end($parties->writes) === ['operating_unit.structure', 'unit-6', null, ['parent_key' => null]]);
assert($parties->expected === ['parent_key' => 5]);
$unit->parent()->associate(OperatingUnit::findOrFail(5));
assert($unit->save());
assert(end($parties->writes) === ['operating_unit.structure', 'unit-6', 'next', ['parent_key' => 5]]);
assert($parties->expected === []);
$before = count($parties->writes);
$stale = (new Party)->newFromBuilder(['key' => 1, 'public_id' => 'party-1', 'contact_phone' => 'old']);
try {
    $stale->update(['contact_phone' => 'replacement']);
    throw new RuntimeException('A stale Party was overwritten.');
} catch (LogicException $exception) {
    assert($exception->getMessage() === 'Party changed. Reload before saving.');
}
Party::setEventDispatcher(new Illuminate\Events\Dispatcher);
Party::creating(static fn () => false);
Party::updating(static fn () => false);
assert(! (new Party(['legal_name' => 'Cancelled']))->save());
assert(! Party::findOrFail(1)->update(['legal_name' => 'Cancelled']));
assert(count($parties->writes) === $before);
assert(Party::insertGetId(['legal_name' => 'Direct']) === 3);
assert(count($parties->writes) === $before + 1);
Party::unsetEventDispatcher();
User::installDirectoryHost($host);
$calls = count($parties->calls);
assert(Party::withDetails()->pluck('public_id', 'key')->all() === [1 => 'party-1']);
assert(Party::withDetails()->whereKey(99)->get()->isEmpty());
assert(count($parties->calls) === $calls);
try {
    Party::select('key')->withDetails()->firstOrFail();
    throw new RuntimeException('Missing Party ID was silently accepted.');
} catch (LogicException $exception) {
    assert($exception->getMessage() === 'Select public_id when loading Party details.');
}
$person = Party::findOrFail(1);
$person->user()->create(['name' => 'Linked']);
assert(end($parties->writes) === ['tenant.user', null, null, ['name' => 'Linked', 'party_key' => 1]]);
$account = User::create(['name' => 'Fixture', 'email' => 'fixture@example.test', 'legal_entity_public_id' => 'a']);
assert($account->update(['status' => 'deactivated']));
assert(end($parties->writes) === ['tenant.user', 'party-3', 'next', ['status' => 'deactivated']]);
assert(Party::whereKey(1)->update(['contact_phone' => '321']) === 1);
assert(end($parties->writes) === ['directory.party', 'party-1', 'first', ['contact_phone' => '321']]);
assert(Party::whereKey(99)->delete() === 0);
assert(Party::updateOrCreate(['public_id' => 'party-1'], ['contact_phone' => '555'])->public_id === 'party-1');
assert(Party::firstOrCreate(['public_id' => 'party-1'])->getKey() === 1);
assert(Party::updateOrInsert(['public_id' => 'party-1'], fn ($exists) => ['contact_phone' => $exists ? '111' : '222']));
assert(end($parties->writes) === ['directory.party', 'party-1', 'first', ['contact_phone' => '111']]);
$db->statement('ALTER TABLE public.nexia_directory_legal_entities ADD COLUMN code TEXT');
assert(LegalEntity::updateOrInsert(['code' => 'C'], ['status' => 'active']));
assert(end($parties->writes) === ['enterprise.legal_entity', null, null, ['code' => 'C', 'status' => 'active']]);
$children = OperatingUnit::findOrFail(5)->children();
$children->select('public_id');
assert(Party::insertUsing(['legal_name'], $children) === 1);
assert(end($parties->writes) === ['directory.party', null, null, ['legal_name' => 'unit-6']]);
assert(Party::insertUsing(['legal_name'], $db->table('app_owned')->selectRaw("'Example' as name")) === 1);
assert(end($parties->writes) === ['directory.party', null, null, ['legal_name' => 'Example']]);
assert(Party::insertUsing(['legal_name'], fn ($query) => $query->from('app_owned')->where('id', 99)) === 0);
assert(LegalEntity::select('public_id')->groupBy('public_id')->havingRaw('count(*) = 1')->update(['status' => 'inactive']) === 3);
assert(LegalEntity::select('public_id')->whereKey(1)->unionAll(LegalEntity::select('public_id')->whereKey([1, 2]))
    ->update(['status' => 'inactive']) === 2);
assert(Party::whereKey(1)->delete() === 1);
assert(end($parties->writes) === ['directory.party', 'party-1', 'first', ['status' => 'archived']]);
assert($linked->delete() && $linked->status === 'archived');
assert($linked->restore() && $linked->status === 'active');
assert(LegalEntity::active()->update(['status' => 'inactive']) === 2);
assert(Party::insert([['legal_name' => 'First'], ['legal_name' => 'Second']]));
assert(Party::insertGetId(['legal_name' => 'Third']) === 3);
assert(Party::insertGetId(['legal_name' => 'Fourth'], 'public_id') === 'party-3');
$before = count($parties->writes);
try {
    Party::insertGetId(['legal_name' => 'Unexpected'], 'unknown');
    throw new RuntimeException('Unknown return field accepted.');
} catch (InvalidArgumentException) {
    assert(count($parties->writes) === $before);
}
assert(Party::withDetails()->whereKey(1)->firstOrFail()->contact_phone === '123');
$db->statement('ALTER TABLE public.nexia_directory_query_users ADD COLUMN public_id TEXT');
$db->statement("UPDATE public.nexia_directory_query_users SET public_id = 'active-user'");
$db->statement("INSERT INTO public.nexia_directory_query_users VALUES (5, 2, '2025-01-01', 'inactive-user')");
assert(User::whereKey(4)->orWhere('key', 5)->restore() === 1);
assert(end($parties->writes) === ['tenant.user', 'inactive-user', null, ['status' => 'active']]);
assert(LegalEntity::whereKey(1)->orWhere('key', 3)->restore() === 1);
assert(end($parties->writes) === ['enterprise.legal_entity', 'c', null, ['status' => 'active']]);
assert(LegalEntity::whereKey(1)->orWhere('key', 2)->updateOrInsert(['public_id' => 'b'], ['code' => 'B']));
assert(end($parties->writes) === ['enterprise.legal_entity', 'b', null, ['code' => 'B']]);
assert(Party::count() === 1);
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
assert(LegalEntity::where('status', 'active')->count() === 1);
assert(Party::matchingName('example')->count() === 0);
assert(LegalEntity::sole()->public_id === 'test-owner');
$reject(fn () => LegalEntity::query()->toBase()->delete());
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
