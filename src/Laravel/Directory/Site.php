<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory;

use Illuminate\Database\Eloquent\Builder;
use Nexia\Laravel\Directory\Internal\UsesDirectoryHost;
use Nexia\Organization\SiteView;

final class Site extends DirectoryModel
{
    use UsesDirectoryHost;

    protected const RESOURCE = 'enterprise.site';

    protected $table = 'public.nexia_directory_query_sites';

    public function scopeForLegalEntity(Builder $query, int|string $legalEntityKey, ?string $asOf = null): Builder
    {
        return $query->whereKey((self::directoryHost()->sites)()->keysForLegalEntity($legalEntityKey, $asOf));
    }

    public function viewForLegalEntity(int|string $legalEntityKey, ?string $asOf = null): ?SiteView
    {
        return (self::directoryHost()->sites)()->findForLegalEntity($this->getKey(), $legalEntityKey, $asOf);
    }

    public static function resolveForLegalEntity(string $publicId, int|string $legalEntityKey, ?string $asOf = null): ?SiteView
    {
        return (self::directoryHost()->sites)()->findByPublicIdForLegalEntity($publicId, $legalEntityKey, $asOf);
    }

    /** @return list<SiteView> */
    public static function optionsForLegalEntity(int|string $legalEntityKey, ?string $asOf = null, string $search = '', int $limit = 50): array
    {
        return (self::directoryHost()->sites)()->optionsForLegalEntity($legalEntityKey, $asOf, $search, $limit);
    }
}
