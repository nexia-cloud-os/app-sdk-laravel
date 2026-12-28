<?php

declare(strict_types=1);

namespace Nexia\ResourceReference\Contracts;

use Nexia\ResourceReference\ResolvedResourceReference;
use Nexia\ResourceReference\ResourceReferenceResolutionContext;

/** Owner-App contribution for resolving one resource identity without exposing its model. */
interface ResourceReferenceResolutionContribution
{
    public function resourceKey(): string;

    /** Apply the same row and field policy as batch and search. Null may mean missing or inaccessible. */
    public function resolve(
        string $resourceId,
        ResourceReferenceResolutionContext $context,
    ): ?ResolvedResourceReference;
}
