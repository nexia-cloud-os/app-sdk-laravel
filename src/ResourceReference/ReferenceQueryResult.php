<?php

declare(strict_types=1);

namespace Nexia\ResourceReference;

use UnexpectedValueException;

/** Typed projections of a single query result or one item of a batch. Never performs a read. */
final class ReferenceQueryResult
{
    private function __construct() {}

    /** @return list<ResolvedResourceReference> */
    public static function items(array $result): array
    {
        if (($result['status'] ?? null) === 'error') {
            throw new ReferenceQueryFailure($result['error']['code'], $result['error']['httpStatus']);
        }
        if (($result['status'] ?? null) !== 'success' || ! is_array($result['data'] ?? null) || ! array_is_list($result['data'])) {
            throw new UnexpectedValueException('Expected a single reference query result.');
        }
        foreach ($result['data'] as $item) {
            if (! $item instanceof ResolvedResourceReference) {
                throw new UnexpectedValueException('Expected a resolved reference.');
            }
        }

        return $result['data'];
    }

    /** @return array<array-key, ResolvedResourceReference> */
    public static function byId(array $result): array
    {
        return array_column(self::items($result), null, 'resourceId');
    }

    public static function page(array $result): ?ResourceReferencePage
    {
        if (($result['status'] ?? null) === 'error' && ($result['error']['code'] ?? null) === 'PAGE_UNAVAILABLE') {
            return null;
        }
        $items = self::items($result);
        $page = $result['page'] ?? null;
        if (! is_array($page)) {
            throw new UnexpectedValueException('Expected a paginated reference query result.');
        }

        return new ResourceReferencePage($items, $page['number'], $page['last'], $page['perPage'], $page['total']);
    }
}
