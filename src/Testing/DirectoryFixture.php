<?php

declare(strict_types=1);

namespace Nexia\Testing;

use Illuminate\Database\PostgresConnection;
use Illuminate\Database\SQLiteConnection;
use LogicException;
use Nexia\Identity\Contracts\Actor;
use Nexia\Identity\Contracts\Party;
use Nexia\Identity\PersonDirectoryEntry;
use Nexia\Identity\PersonProfileView;
use Nexia\Organization\SiteView;
use Nexia\Laravel\Directory\Internal\DirectoryHost;
use Nexia\Organization\Contracts\LegalEntity;
use Nexia\Organization\Contracts\OperatingUnit;
use PDO;
use WeakReference;

/** Standalone tests only. Each application owns its own in-memory projection and host replies. */
final class DirectoryFixture
{
    private object $parties;
    private SQLiteConnection|PostgresConnection $db;
    private string $schema;
    private array $sites = [];
    public array $emailReads = [];
    private array $entities = [];
    private array $units = [];
    private array $members = [];
    private array $affiliations = [];
    private array $users = [];
    private array $deleted = [];
    private array $people = [];
    private array $canonical = [];
    private array $profiles = [];
    public array $profileReads = [];
    public array $canonicalReads = [];

    public static function forTest(?PostgresConnection $connection = null): self
    {
        $app = app();
        if (PHP_SAPI !== 'cli' || (! class_exists(\PHPUnit\Framework\TestCase::class, false)
            && ! ($app instanceof \Illuminate\Foundation\Application && $app->bound('env') && $app->runningUnitTests()))) {
            throw new LogicException('Directory fixtures require a standalone test.');
        }

        if (! $app->bound(self::class)) {
            $app->instance(self::class, new self($connection));
        }
        $fixture = $app->make(self::class);
        if ($connection !== null && $fixture->db !== $connection) {
            throw new LogicException('Directory fixture already uses another connection.');
        }

        return $fixture;
    }

    private function __construct(?PostgresConnection $connection)
    {
        $this->db = $connection ?? new SQLiteConnection(new PDO('sqlite::memory:'));
        $this->schema = $connection === null ? 'public' : 'pg_temp';
        if ($connection === null) {
            $this->db->statement("ATTACH DATABASE ':memory:' AS public");
        }
        $create = $connection === null ? 'CREATE TABLE public.' : 'CREATE TEMPORARY TABLE pg_temp.';
        $this->db->statement($create.'nexia_directory_legal_entities (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, code TEXT, active INTEGER, party_public_id TEXT)');
        $this->db->statement($create.'nexia_directory_operating_units (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, code TEXT, parent_key INTEGER, classification TEXT, accent_color TEXT)');
        $this->db->statement($create.'nexia_directory_query_users (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, party_key INTEGER, verified INTEGER, deleted_at TEXT)');
        $this->db->statement($create.'nexia_directory_parties (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, person INTEGER, organization INTEGER, archived INTEGER, deleted_at TEXT)');
        $this->db->statement($create.'nexia_directory_query_sites (key INTEGER PRIMARY KEY, public_id TEXT, label TEXT, code TEXT, type TEXT, timezone TEXT, address TEXT)');
        // Host registrations outlive individual tests when a test double captures the application.
        $weak = WeakReference::create($this);
        $fixture = static fn () => $weak->get() ?? throw new LogicException('Directory fixture expired.');
        $unsupported = static fn () => throw new LogicException('No fixture for this host operation.');
        $this->parties = new class($this->people, $this->canonical, $this->canonicalReads, $this->profiles, $this->emailReads) {
            public function __construct(private array &$people, private array &$canonical, private array &$reads, private array &$profiles, private array &$emailReads) {}

            public function findByKey(int|string $key): ?Party
            {
                return $this->people[$key] ?? null;
            }

            public function activePeopleByEmails(array $emails, int $limit): array
            {
                $this->emailReads[] = $emails;
                $matches = [];
                foreach ($this->profiles as $key => $profile) {
                    $email = mb_strtolower(trim($profile->contactEmail ?? ''));
                    $party = $this->people[$key] ?? null;
                    if ($email !== '' && in_array($email, $emails, true) && $party?->isPerson() && ! $party->isArchived() && count($matches[$email] ?? []) < $limit) {
                        $matches[$email][] = $party;
                    }
                }

                return $matches;
            }

            public function activeSearch(string $search, int $limit): array
            {
                return array_slice(array_filter($this->people, fn ($party) => ! $party->isArchived()
                    && str_contains(mb_strtolower($party->displayLabel()), mb_strtolower($search))), 0, $limit);
            }

            public function searchActivePeople(string $search, int $limit, array $excluded): array
            {
                $entries = [];
                foreach ($this->activeSearch($search, count($this->people)) as $key => $party) {
                    if ($party->isPerson() && ! in_array($party->key(), $excluded, true)) {
                        $entries[] = new PersonDirectoryEntry($party->key(), $party->publicId(), $party->displayLabel(), $this->profiles[$party->key()]->contactEmail ?? null);
                    }
                }

                return array_slice($entries, 0, $limit);
            }

            public function orderByDisplayLabel($query, string $column, string $direction)
            {
                return $query->orderBy('display_label', $direction);
            }

            public function whereDisplayLabelMatches($query, string $column, string $search)
            {
                $term = mb_strtolower($search);
                $matches = array_filter($this->people, fn ($party) => str_contains(mb_strtolower($party->displayLabel()), $term)
                    || str_contains(mb_strtolower($this->profiles[$party->key()]->legalName ?? ''), $term));

                return $query->whereIn($column, array_keys($matches));
            }

            public function findCanonicalByPublicIds(array $ids): array
            {
                $this->reads[] = $ids;

                return array_intersect_key($this->canonical, array_flip(array_map('strtolower', $ids)));
            }
        };
        (new DirectoryHost($fixture, $fixture, static fn () => $fixture()->parties, $unsupported, $fixture, $fixture, projection: static fn () => $fixture()->db))->install();
    }

    public function entity(int|string $key, LegalEntity $entity, bool $active = true): self
    {
        $this->entities[$key] = $entity;
        $this->db->table($this->schema.'.nexia_directory_legal_entities')->updateOrInsert(['key' => $key], [
            'public_id' => $entity->publicId(), 'display_label' => $entity->displayLabel(),
            'code' => $entity->code(), 'active' => $active, 'party_public_id' => $entity->partyPublicId(),
        ]);

        return $this;
    }

    public function removeEntity(int|string $key): void
    {
        unset($this->entities[$key]);
        $this->db->table($this->schema.'.nexia_directory_legal_entities')->where('key', $key)->delete();
    }

    public function unit(OperatingUnit $unit, array $entityKeys): self
    {
        $key = $unit->key();
        $this->units[$key] = $unit;
        $this->affiliations[$key] = array_fill_keys($entityKeys, true);
        $this->db->table($this->schema.'.nexia_directory_operating_units')->updateOrInsert(['key' => $key], [
            'public_id' => $unit->publicId(), 'display_label' => $unit->displayLabel(),
            'code' => $unit->code(), 'parent_key' => $unit->parentKey(),
            'classification' => $unit->classification(), 'accent_color' => $unit->accentColor(),
        ]);

        return $this;
    }

    public function removeUnit(int|string $key): void
    {
        unset($this->units[$key], $this->affiliations[$key]);
        $this->db->table($this->schema.'.nexia_directory_operating_units')->where('key', $key)->delete();
    }

    public function actor(Actor $actor, array $entityKeys = [], bool $deleted = false): self
    {
        $key = $actor->key();
        $this->users[$key] = $actor;
        $this->deleted[$key] = $deleted;
        $this->members[$key] = array_fill_keys($deleted ? [] : $entityKeys, true);
        $this->db->table($this->schema.'.nexia_directory_query_users')->updateOrInsert(['key' => $key], [
            'public_id' => $actor->publicId(), 'display_label' => $actor->displayLabel(), 'party_key' => $actor->partyKey(),
            'verified' => $actor->isVerified(), 'deleted_at' => $deleted ? '2000-01-01' : null,
        ]);

        return $this;
    }

    public function removeParty(int|string $key): void
    {
        unset($this->people[$key], $this->profiles[$key]);
        $this->canonical = array_filter($this->canonical, fn ($party) => $party->key() !== $key);
        $this->db->table($this->schema.'.nexia_directory_parties')->where('key', $key)->delete();
    }

    public function party(Party $party, array $aliases = []): self
    {
        $key = $party->key();
        $this->people[$key] = $party;
        foreach ([$party->publicId(), ...$aliases] as $id) {
            $this->canonical[strtolower($id)] = $party;
        }
        $this->db->table($this->schema.'.nexia_directory_parties')->updateOrInsert(['key' => $key], [
            'public_id' => $party->publicId(), 'display_label' => $party->displayLabel(),
            'person' => $party->isPerson(), 'organization' => $party->isOrganization(), 'archived' => $party->isArchived(),
        ]);

        return $this;
    }

    public function site(SiteView $site, int|string $entity): self
    {
        $this->sites[$entity][$site->key] = $site;
        $this->db->table($this->schema.'.nexia_directory_query_sites')->updateOrInsert(['key' => $site->key], [
            'public_id' => $site->publicId, 'label' => $site->label, 'code' => $site->code,
            'type' => $site->type, 'timezone' => $site->timezone,
        ]);

        return $this;
    }

    /** @internal */
    public function keysForLegalEntity(int|string $entity, ?string $asOf): array
    {
        return array_keys($this->sites[$entity] ?? []);
    }

    /** @internal */
    public function findForLegalEntity(int|string $key, int|string $entity, ?string $asOf): ?SiteView
    {
        return $this->sites[$entity][$key] ?? null;
    }

    /** @internal */
    public function findByPublicIdForLegalEntity(string $id, int|string $entity, ?string $asOf): ?SiteView
    {
        foreach ($this->sites[$entity] ?? [] as $site) {
            if ($site->publicId === $id) {
                return $site;
            }
        }

        return null;
    }

    /** @internal */
    public function optionsForLegalEntity(int|string $entity, ?string $asOf, string $search, int $limit): array
    {
        return array_slice(array_filter($this->sites[$entity] ?? [], fn ($site) => str_contains($site->label, $search)), 0, $limit);
    }

    public function removeProfile(int|string $key): void
    {
        unset($this->profiles[$key]);
    }

    public function profile(int|string $key, PersonProfileView $profile): self
    {
        $this->profiles[$key] = $profile;

        return $this;
    }

    /** @internal */
    public function findLegalEntitiesByKeys(array $keys): array
    {
        return array_intersect_key($this->entities, array_flip($keys));
    }

    /** @internal */
    public function legalEntityPublicIdsByKeys(array $keys): array
    {
        return array_map(fn ($owner) => $owner->publicId(), $this->findLegalEntitiesByKeys($keys));
    }

    /** @internal */
    public function findOperatingUnitsByKeys(array $keys): array
    {
        return array_intersect_key($this->units, array_flip($keys));
    }

    /** @internal */
    public function operatingUnitPublicIdsByKeys(array $keys): array
    {
        return array_map(fn ($unit) => $unit->publicId(), $this->findOperatingUnitsByKeys($keys));
    }

    /** @internal */
    public function findLegalEntityByKey(int|string $key): ?LegalEntity
    {
        return $this->entities[$key] ?? null;
    }

    /** @internal */
    public function findOperatingUnitByKey(int|string $key): ?OperatingUnit
    {
        return $this->units[$key] ?? null;
    }

    /** @internal */
    public function operatingUnitKeysForLegalEntity(int|string $key): array
    {
        return array_keys(array_filter($this->affiliations, fn ($entities) => isset($entities[$key])));
    }

    /** @internal */
    public function effectiveOperatingUnitsForLegalEntity(int|string $key, ?string $asOf = null): array
    {
        return array_intersect_key($this->units, array_flip($this->operatingUnitKeysForLegalEntity($key)));
    }

    /** @internal */
    public function isOperatingUnitAffiliatedWithLegalEntity(int|string $unit, int|string $entity): bool
    {
        return isset($this->affiliations[$unit][$entity]);
    }

    /** @internal */
    public function activeForLegalEntity(int|string $key): array
    {
        return array_filter($this->users, fn ($user) => isset($this->members[$user->key()][$key]));
    }

    /** @internal */
    public function activeByPublicIdForLegalEntity(string $id, int|string $entity): ?Actor
    {
        foreach ($this->activeForLegalEntity($entity) as $actor) {
            if ($actor->publicId() === $id) {
                return $actor;
            }
        }

        return null;
    }

    /** @internal */
    public function findByKey(int|string $key, bool $includeDeleted = false): ?Actor
    {
        return ! $includeDeleted && ($this->deleted[$key] ?? false) ? null : ($this->users[$key] ?? null);
    }

    /** @internal */
    public function findByPartyKeys(array $keys): array
    {
        $this->profileReads[] = $keys;

        return array_intersect_key($this->profiles, array_flip($keys));
    }
}
