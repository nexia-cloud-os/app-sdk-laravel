<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Nexia\Laravel\Directory\Internal\UsesDirectoryHost;
use Nexia\Organization\Contracts\LegalEntity as LegalEntityContext;

final class LegalEntity extends DirectoryModel
{
    use UsesDirectoryHost;

    protected const RESOURCE = 'enterprise.legal_entity';

    protected $table = 'public.nexia_directory_legal_entities';

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_public_id', 'public_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('active'), true);
    }

    public function context(): ?LegalEntityContext
    {
        return (self::directoryHost()->organizations)()->findLegalEntityByKey($this->getKey());
    }
}
