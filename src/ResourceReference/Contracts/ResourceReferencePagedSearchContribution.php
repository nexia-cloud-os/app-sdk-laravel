<?php

declare(strict_types=1);

namespace Nexia\ResourceReference\Contracts;

use Nexia\ResourceReference\ResourceReferencePage;
use Nexia\ResourceReference\ResourceReferenceResolutionContext;

/** Selector-grade owner search with pagination and a type-level authorization probe. */
interface ResourceReferencePagedSearchContribution extends ResourceReferenceSearchContribution
{
    /** Check admission for this actor, organization and purpose. Enforce row access on every read. */
    public function authorized(ResourceReferenceResolutionContext $context): bool;

    /** Count and page the same authorized, filtered selection in stable order. Propagate failures. */
    public function searchPage(
        string $query,
        ResourceReferenceResolutionContext $context,
        int $page,
        int $perPage,
    ): ResourceReferencePage;
}
