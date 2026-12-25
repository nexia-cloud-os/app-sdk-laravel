<?php

declare(strict_types=1);

namespace Nexia\ResourceReference\Contracts;

use Nexia\ResourceReference\ResourceReferenceResolutionContext;

/** Lookup capability checks. Use ResourceReferenceQueries for reads. */
interface ResourceReferences
{
    public function authorized(string $resourceKey, ResourceReferenceResolutionContext $context): bool;

    public function hasProvider(string $resourceKey): bool;
}
