<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Nexia\Laravel\Directory\Internal\UsesDirectoryHost;
use Nexia\Organization\Contracts\OperatingUnit as OperatingUnitContext;
use Nexia\Organization\OperatingUnitEvidence;

final class OperatingUnit extends DirectoryModel
{
    use UsesDirectoryHost;

    protected const RESOURCE = 'operating_unit.structure';

    protected $table = 'public.nexia_directory_operating_units';

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_key');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_key');
    }

    public function scopeAffiliatedWithLegalEntity(Builder $query, int|string $legalEntityKey): Builder
    {
        return $query->whereKey((self::directoryHost()->organizations)()->operatingUnitKeysForLegalEntity($legalEntityKey));
    }

    public function scopeForLegalEntity(Builder $query, int|string $legalEntityKey, ?string $asOf = null): Builder
    {
        $units = (self::directoryHost()->organizations)()->effectiveOperatingUnitsForLegalEntity($legalEntityKey, $asOf);

        return $query->whereKey(array_map(static fn (OperatingUnitContext $unit) => $unit->key(), $units));
    }

    public function isAffiliatedWith(int|string $legalEntityKey): bool
    {
        return (self::directoryHost()->organizations)()->isOperatingUnitAffiliatedWithLegalEntity($this->getKey(), $legalEntityKey);
    }

    private static function evidenceSource(): object
    {
        if (self::directoryHost()->evidence === null) {
            throw new \LogicException('Operating unit evidence requires the host transaction.');
        }

        return (self::directoryHost()->evidence)();
    }

    public function evidence(): ?OperatingUnitEvidence
    {
        return self::evidenceSource()->findByKey($this->getKey());
    }

    /** @return list<OperatingUnitEvidence> */
    public static function effectiveEvidence(int|string $legalEntityKey): array
    {
        return self::evidenceSource()->effectiveForLegalEntity($legalEntityKey);
    }

    /** Requires the host transaction. Never substitute an unlocked read. */
    public static function lockEvidence(string $publicId, int|string $legalEntityKey): ?OperatingUnitEvidence
    {
        return self::evidenceSource()->lockForLegalEntity($publicId, $legalEntityKey);
    }

    public function context(): ?OperatingUnitContext
    {
        return (self::directoryHost()->organizations)()->findOperatingUnitByKey($this->getKey());
    }
}
