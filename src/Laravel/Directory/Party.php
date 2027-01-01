<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Nexia\Identity\Contracts\Actor;
use Nexia\Identity\Contracts\Party as PartyIdentity;
use Nexia\Identity\PartyRelationship;
use Nexia\Identity\PersonDirectoryEntry;
use Nexia\Identity\PersonProfileView;
use Nexia\Laravel\Directory\Internal\UsesDirectoryHost;

final class Party extends DirectoryModel
{
    use UsesDirectoryHost;

    use SoftDeletes;

    protected const INACTIVE = 'archived';

    protected function runSoftDelete()
    {
        parent::performDeleteOnModel();
    }

    public function restore()
    {
        return parent::restore();
    }

    protected $table = 'public.nexia_directory_parties';

    protected const RESOURCE = 'directory.party';

    public function legalEntity(): HasOne
    {
        return $this->hasOne(LegalEntity::class, 'party_public_id', 'public_id');
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'party_key');
    }

    /** Hydrate the selected rows in batches, keeping SQL filters on the basic directory. */
    public function scopeWithDetails(Builder $query): Builder
    {
        return $query->afterQuery(static function ($rows) {
            // Laravel also invokes afterQuery for scalar pluck results.
            if (! $rows->first() instanceof self) {
                return $rows;
            }
            $ids = $rows->pluck('public_id');
            if ($ids->containsStrict(null)) {
                throw new \LogicException('Select public_id when loading Party details.');
            }
            $profiles = self::details($ids->all());
            foreach ($rows as $row) {
                $profile = $profiles->get(strtolower($row->public_id));
                if ($profile !== null) {
                    $row->setRawAttributes($profile->getAttributes() + $row->getAttributes(), true);
                }
            }

            return $rows;
        });
    }

    protected function casts(): array
    {
        return ['person' => 'boolean', 'organization' => 'boolean', 'archived' => 'boolean'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), 'active');
    }

    public function scopeMatchingName(Builder $query, string $search): Builder
    {
        $term = '%'.addcslashes($search, '\\%_').'%';

        return $query->where(fn (Builder $names) => $names
            ->whereLike($this->qualifyColumn('display_name'), $term)
            ->orWhereLike($this->qualifyColumn('legal_name'), $term));
    }

    public function scopeWithRoles(Builder $query, Actor $actor, array $roles): Builder
    {
        $directory = (self::directoryHost()->relationships)();
        $ids = [];
        for ($page = 1; ; $page++) {
            $result = $directory->search($actor, '', $roles, [], $page, 100);
            foreach ($result['items'] as $party) {
                $ids[$party['public_id']] = true;
            }
            if (! $result['has_more']) {
                $column = $this->qualifyColumn('public_id');
                // A single bound JSON array avoids PostgreSQL's parameter limit on large role sets.
                if ($query->getConnection()->getDriverName() === 'pgsql' && count($ids) > 10000) {
                    $wrapped = $query->getQuery()->getGrammar()->wrap($column);

                    return $query->whereRaw($wrapped.'::text in (select json_array_elements_text(?::json))', [
                        json_encode(array_keys($ids), JSON_THROW_ON_ERROR),
                    ]);
                }

                return $query->whereIn($column, array_keys($ids));
            }
        }
    }

    public static function searchByRoles(Actor $actor, array $roles, string $search = '', array $types = [], int $perPage = 25, int $page = 1): Paginator
    {
        $result = (self::directoryHost()->relationships)()->search($actor, $search, $roles, $types, $page, $perPage);

        return (new Paginator($result['items'], $perPage, $page))->hasMorePagesWhen($result['has_more']);
    }

    /** @return Collection<string, self> Authorized, exact profiles keyed by public ID. */
    public static function details(array $publicIds): Collection
    {
        if ($publicIds === []) {
            return collect();
        }
        $directory = (self::directoryHost()->parties)();
        if (! method_exists($directory, 'details')) {
            throw new \LogicException('The host does not support Party detail reads.');
        }
        return self::readByPublicId($publicIds, static function (array $ids) use ($directory): array {
            $profiles = [];
            foreach ($directory->details($ids) as $row) {
                $profiles[$row['public_id']] = (new self)->newFromBuilder($row);
            }

            return $profiles;
        });
    }

    /** Each host call accepts at most 100 distinct lowercase IDs. Preserve omissions. */
    private static function readByPublicId(array $publicIds, callable $read): Collection
    {
        $result = [];
        foreach (array_chunk(array_unique(array_map(strtolower(...), $publicIds)), 100) as $ids) {
            $result += $read($ids);
        }

        return collect($result);
    }

    public static function canonical(string $publicId): ?self
    {
        return self::canonicalMany([$publicId])->first();
    }

    public static function canonicalMany(array $publicIds): Collection
    {
        $parties = (self::directoryHost()->parties)()->findCanonicalByPublicIds($publicIds);

        return collect(array_values($parties))->map(self::fromIdentity(...));
    }

    public static function peopleByEmail(string $email, int $limit = 2): Collection
    {
        return self::peopleByEmails([$email], $limit)->get(mb_strtolower(trim($email)), collect());
    }

    public static function peopleByEmails(array $emails, int $limit = 2): Collection
    {
        return collect((self::directoryHost()->parties)()->activePeopleByEmails($emails, $limit))
            ->map(static fn (array $people) => collect($people)->map(self::fromIdentity(...)));
    }

    public static function searchPeople(string $search, int $limit = 25, array $excludedKeys = []): Collection
    {
        return collect((self::directoryHost()->parties)()->searchActivePeople($search, $limit, $excludedKeys))
            ->map(static fn (PersonDirectoryEntry $person) => (new self)->newFromBuilder([
                'key' => $person->key, 'public_id' => $person->publicId, 'display_label' => $person->displayLabel,
                'person' => true, 'organization' => false, 'archived' => false, 'contact_email' => $person->contactEmail,
            ]));
    }

    public static function roles(Actor $actor, array $publicIds): Collection
    {
        $directory = (self::directoryHost()->relationships)();

        return self::readByPublicId($publicIds, static fn (array $ids) => $directory->activeRoles($actor, $ids));
    }

    public static function relationships(Actor $actor, array $publicIds): Collection
    {
        $directory = (self::directoryHost()->relationships)();

        return self::readByPublicId($publicIds, static fn (array $ids) => $directory->activeRelationships($actor, $ids));
    }

    public static function relationship(Actor $actor, string $publicId): ?PartyRelationship
    {
        return (self::directoryHost()->relationships)()->findVisibleByPublicId($actor, $publicId);
    }

    /** @return Collection<int|string, PersonProfileView> Authorized profiles keyed by Party key. */
    public static function profiles(array $partyKeys): Collection
    {
        return collect((self::directoryHost()->profiles)()->findByPartyKeys($partyKeys));
    }

    public function profile(): ?PersonProfileView
    {
        return self::profiles([$this->getKey()])->get($this->getKey());
    }

    public function scopeOrderedByDisplayLabel(Builder $query, string $direction = 'asc'): Builder
    {
        return (self::directoryHost()->parties)()->orderByDisplayLabel($query, $this->getQualifiedKeyName(), $direction);
    }

    public function scopeMatchingDisplayLabel(Builder $query, string $search): Builder
    {
        return (self::directoryHost()->parties)()->whereDisplayLabelMatches($query, $this->getQualifiedKeyName(), $search);
    }

    public static function searchActive(string $search, int $limit = 25): Collection
    {
        return collect((self::directoryHost()->parties)()->activeSearch($search, $limit))->map(self::fromIdentity(...));
    }

    private static function fromIdentity(PartyIdentity $party): self
    {
        return (new self)->newFromBuilder([
            'key' => $party->key(), 'public_id' => $party->publicId(), 'display_label' => $party->displayLabel(),
            'person' => $party->isPerson(), 'organization' => $party->isOrganization(), 'archived' => $party->isArchived(),
        ]);
    }
}
