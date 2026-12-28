<?php

declare(strict_types=1);

namespace Nexia\ResourceReference\Contracts;

use Nexia\ResourceReference\ResourceReferenceResolutionContext;

/** Lookup capability checks. Use ResourceReferenceQueries for reads. */
interface ResourceReferences
{
    /** Capability probe only. Success does not establish row visibility or complete coverage. */
    public function authorized(string $resourceKey, ResourceReferenceResolutionContext $context): bool;

    /** Provider presence alone cannot establish operational state or permission. See ReferenceAvailability. */
    public function hasProvider(string $resourceKey): bool;
}
