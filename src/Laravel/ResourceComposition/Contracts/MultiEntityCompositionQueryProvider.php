<?php

declare(strict_types=1);

namespace Nexia\Laravel\ResourceComposition\Contracts;

/**
 * A composition provider that applies every authorized organization target
 * before joins, aggregation and pagination, without duplicating its grain.
 *
 * Providers requiring a same-App legal-entity parent may declare
 * public static function compositionParentResource(): string. The host
 * scopes the parent's read separately. Intersect it with the child targets
 * and apply parent row visibility before aggregating. Optional for compatibility
 * with providers built against earlier SDK versions.
 */
interface MultiEntityCompositionQueryProvider extends AuthorizedCompositionQueryProvider {}
