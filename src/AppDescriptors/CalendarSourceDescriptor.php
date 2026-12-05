<?php

declare(strict_types=1);

namespace Nexia\AppDescriptors;

use InvalidArgumentException;
use Nexia\AppDescriptors\Contracts\AppDescriptor;
use Nexia\ResourceReference\ResourceRef;

/** Allows Core's personal calendar to discover an existing actor-scoped App calendar read. */
final readonly class CalendarSourceDescriptor implements AppDescriptor
{
    public function __construct(
        public string $appKey,
        public string $resourceKey,
        public string $source,
        public string $labelKey,
        public string $permission,
        public DescriptorStatus $status = DescriptorStatus::Active,
    ) {
        if (! ResourceRef::hasCanonicalIdentity($appKey, $resourceKey)
            || ! preg_match('/\A[a-z][a-z0-9-]{0,59}\z/D', $source)
            || ! str_starts_with($labelKey, $appKey.'.')
            || ! str_starts_with($permission, $appKey.'.')) {
            throw new InvalidArgumentException('Calendar source declarations must use App-owned identifiers.');
        }
    }

    public function descriptorKey(): string
    {
        return $this->appKey.'.'.$this->source;
    }
}
