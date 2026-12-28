<?php

declare(strict_types=1);

namespace Nexia\ResourceReference;

use DateTimeImmutable;
use InvalidArgumentException;
use Exception;
use Nexia\Laravel\Support\LaravelQueryFailure;

/** Shared query selector validation for host and runtime implementations. */
trait ResourceReferenceQuerySupport
{
    public function query(string $resourceKey, ResourceReferenceResolutionContext $context): ResourceReferenceQuery
    {
        if (func_num_args() !== 2) {
            throw new InvalidArgumentException('Reference query accepts a resource key and context only.');
        }

        return new ResourceReferenceQuery($this, $resourceKey, $context, $this->runReferenceQuery(...));
    }

    public function queryBatch(array $requests): ResourceReferenceQueryBatch
    {
        if (func_num_args() !== 1) {
            throw new InvalidArgumentException('Reference query batch accepts one query list only.');
        }

        return new ResourceReferenceQueryBatch($this, $requests, $this->runReferenceQueryBatch(...));
    }

    private function runReferenceQuery(string $resourceKey, ResourceReferenceResolutionContext $context, array $options): array
    {
        try {
            $providerFilters = ($options['_provider_filters'] ?? false) === true;
            $strictSchema = ($options['_query_schema'] ?? false) === true
                || (! $providerFilters && ($context->filters !== [] || $context->sort !== null));
            unset($options['_query_schema'], $options['_provider_filters']);
            if (isset($options['_invalid'])) {
                return $this->referenceQueryError('INVALID_ARGUMENT');
            }
            if (trim($resourceKey) === '' || trim($resourceKey) !== $resourceKey || mb_strlen($resourceKey) > 160) {
                throw new InvalidArgumentException('A bounded resource key is required.');
            }

            if ($context->includeProtectedValues && (array_diff(array_keys($options), ['id', 'ids']) !== []
                || array_key_exists('id', $options) === array_key_exists('ids', $options))) {
                throw new ReferenceQueryFailure('PROTECTED_VALUES_UNAVAILABLE', null);
            }

            if ($strictSchema && $context->effectiveThrough !== null && ! $context->includeProtectedValues
                && (array_key_exists('id', $options) xor array_key_exists('ids', $options))
                && array_diff(array_keys($options), ['id', 'ids']) === []) {
                $ids = array_key_exists('id', $options) ? [$options['id']] : $options['ids'];
                if (! is_array($ids) || ! $this->validReferenceIds($ids)) {
                    throw new InvalidArgumentException('Invalid reference ID selector.');
                }
                $this->assertReferenceQuerySupported(array_key_exists('id', $options) ? 'resolve' : 'resolveMany');
                $this->assertReferenceQuerySupported('resolveManyGrouped');
                $groups = ['query-0' => ['resource_ids' => $ids, 'as_of' => $context->asOf,
                    'effective_through' => $context->effectiveThrough, 'filters' => $context->filters]];
                $grouped = $this->executeReferenceGroupedQuery($resourceKey, $groups, $context, true, false);

                return $this->referenceQuerySuccess($grouped['query-0'] ?? [], $options);
            }
            if ($strictSchema && (! array_key_exists('search', $options)
                || (! array_key_exists('page', $options) && ! array_key_exists('per_page', $options)))) {
                throw new ReferenceQueryFailure('UNSUPPORTED_IMPLEMENTATION', null);
            }

            return $this->referenceQuerySuccess($this->executeReferenceQuery($resourceKey, $context, $options, $strictSchema), $options);
        } catch (Exception $error) {
            return $this->referenceQueryException($error);
        }
    }

    private function executeReferenceQuery(string $resourceKey, ResourceReferenceResolutionContext $context, array $options, bool $strictSchema = false): ResolvedResourceReference|ResourceReferencePage|array|null
    {
        if (array_key_exists('complete', $options)) {
            if ($options['complete'] !== true || array_diff(array_keys($options), ['queries', 'from', 'until', 'complete']) !== []
                || ! is_array($options['queries'] ?? null)
                || $options['queries'] === [] || count($options['queries']) > 100
                || array_filter($options['queries'], static fn (mixed $term): bool => ! is_string($term) || $term === '' || mb_strlen($term) > 160) !== []
                || ! ($options['from'] ?? null) instanceof DateTimeImmutable
                || ! ($options['until'] ?? null) instanceof DateTimeImmutable || $options['from'] > $options['until']) {
                throw new InvalidArgumentException('Invalid complete effective-range query options.');
            }
            $this->assertReferenceQuerySupported('searchCompleteEffectiveRange');
            $result = $this->executeReferenceCompleteRangeQuery($resourceKey, array_values(array_unique($options['queries'])),
                $options['from'], $options['until'], $context);
            if ($result === null) {
                throw new ReferenceQueryFailure('COMPLETE_RANGE_UNAVAILABLE', null);
            }

            return $result;
        }
        if (array_key_exists('from', $options) || array_key_exists('until', $options) || array_key_exists('queries', $options)) {
            $list = array_key_exists('queries', $options);
            $allowed = $list ? ['queries', 'from', 'until', 'limit'] : ['from', 'until', 'page', 'per_page'];
            if (array_diff(array_keys($options), $allowed) !== []
                || ! ($options['from'] ?? null) instanceof DateTimeImmutable
                || ! ($options['until'] ?? null) instanceof DateTimeImmutable
                || ($list && (! is_array($options['queries'])
                    || array_filter($options['queries'], static fn ($term): bool => ! is_string($term)) !== []
                    || (array_key_exists('limit', $options) && ! is_int($options['limit']))))
                || (! $list && ((array_key_exists('page', $options) && ! is_int($options['page']))
                    || (array_key_exists('per_page', $options) && ! is_int($options['per_page']))))) {
                throw new InvalidArgumentException('Invalid effective-range query options.');
            }

            $this->assertReferenceQuerySupported($list ? 'searchEffectiveRange' : 'searchEffectiveRangePage');

            return $list
                ? $this->executeReferenceEffectiveRangeQuery($resourceKey, $options['queries'], $options['from'], $options['until'], $context, $options['limit'] ?? 10000, true)
                : $this->executeReferenceEffectiveRangePageQuery($resourceKey, $options['from'], $options['until'], $context, $options['page'] ?? 1, $options['per_page'] ?? 500, true);
        }
        if (array_key_exists('search', $options)) {
            $paged = array_key_exists('page', $options) || array_key_exists('per_page', $options);
            if (array_diff(array_keys($options), ['search', 'limit', 'page', 'per_page']) !== []
                || ! is_string($options['search'])
                || ($paged && (array_key_exists('limit', $options)
                    || (array_key_exists('page', $options) && ! is_int($options['page']))
                    || (array_key_exists('per_page', $options) && ! is_int($options['per_page']))))
                || (! $paged && array_key_exists('limit', $options) && ! is_int($options['limit']))) {
                throw new InvalidArgumentException('Invalid reference search options.');
            }

            $this->assertReferenceQuerySupported($paged ? 'searchPage' : 'search');

            return $this->executeReferenceSearchQuery($resourceKey, $context, $options['search'],
                $paged ? ($options['page'] ?? 1) : null, $paged ? ($options['per_page'] ?? 25) : null,
                $paged ? null : ($options['limit'] ?? 25), true, $strictSchema);
        }
        if (array_diff(array_keys($options), ['id', 'ids']) !== []
            || array_key_exists('id', $options) === array_key_exists('ids', $options)
            || (array_key_exists('id', $options)
                ? ! $this->validReferenceIds([$options['id']])
                : ! is_array($options['ids']) || ! $this->validReferenceIds($options['ids']))) {
            throw new InvalidArgumentException('Specify exactly one reference ID selector.');
        }

        $this->assertReferenceQuerySupported(array_key_exists('id', $options) ? 'resolve' : 'resolveMany');

        return $this->executeReferenceIdQuery($resourceKey, $context, $options['id'] ?? null, $options['ids'] ?? null, true);
    }

    private function runReferenceQueryBatch(array $requests, bool $sharedFailure = false): array
    {
        if (! array_is_list($requests)) {
            return $this->referenceQueryError('INVALID_BATCH');
        }
        $providerContext = [];
        foreach ($requests as $index => &$item) {
            if (! is_array($item) || array_diff(array_keys($item), ['resource_key', 'context', 'options']) !== []
                || ! is_string($item['resource_key'] ?? null) || trim($item['resource_key']) === ''
                || trim($item['resource_key']) !== $item['resource_key'] || mb_strlen($item['resource_key']) > 160
                || ! ($item['context'] ?? null) instanceof ResourceReferenceResolutionContext
                || ! is_array($item['options'] ?? null)) {
                return $this->referenceQueryError('INVALID_BATCH');
            }
            $providerContext[$index] = ($item['options']['_provider_filters'] ?? false) === true;
            unset($item['options']['_provider_filters']);
        }
        unset($item);

        $results = [];
        for ($i = 0, $count = count($requests); $i < $count;) {
            $item = $requests[$i];
            $context = $item['context'];
            if ($sharedFailure && isset($item['options']['from'], $item['options']['page'])
                && method_exists($this, 'effectiveRangePageBatchLimit') && $this->canCombineReferenceSearches()
                && $this->referenceQuerySupports('searchEffectiveRangePage')) {
                $range = [];
                $limit = $this->effectiveRangePageBatchLimit();
                for ($j = $i; $j < $count && count($range) < $limit; $j++) {
                    $next = $requests[$j];
                    $scope = $next['context'];
                    $options = $next['options'];
                    // Range pages can span entities, but the callback has one authenticated actor.
                    if ($scope->actor !== $context->actor || $scope->purpose !== $context->purpose
                        || $next['resource_key'] !== $item['resource_key'] || $scope->includeProtectedValues
                        || $scope->filters !== [] || $scope->sort !== null
                        || array_diff(array_keys($options), ['from', 'until', 'page', 'per_page']) !== []
                        || ! ($options['from'] ?? null) instanceof DateTimeImmutable
                        || ! ($options['until'] ?? null) instanceof DateTimeImmutable
                        || ! is_int($options['page'] ?? null) || ! is_int($options['per_page'] ?? null)) {
                        break;
                    }
                    $range[] = $next;
                }
                if (count($range) > 1) {
                    try {
                        array_push($results, ...$this->executeRangePageBatch($range));
                    } catch (Exception $error) {
                        foreach ($range as $_) {
                            $results[] = $this->referenceQueryException($error);
                        }
                    }
                    $i += count($range);
                    continue;
                }
            }
            $ids = $item['options']['ids'] ?? null;
            if ($i + 1 < $count && is_array($ids) && count($item['options']) === 1 && ! $context->includeProtectedValues
                && (($context->filters === [] && $context->sort === null) || $providerContext[$i])
                && $requests[$i + 1]['options'] === $item['options']
                && $this->referenceQuerySupports('resolveMany') && $this->validReferenceIds($ids)) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $next = $requests[$j];
                    $scope = $next['context'];
                    if ($next['options'] !== $item['options'] || $providerContext[$j] !== $providerContext[$i]
                        || $next['resource_key'] !== $item['resource_key'] || ! $this->sameBatchScope($context, $scope)
                        || $scope->includeProtectedValues || $scope->filters !== $context->filters
                        || ! $this->sameReferenceDate($scope->asOf, $context->asOf)
                        || ! $this->sameReferenceDate($scope->effectiveThrough, $context->effectiveThrough)) {
                        break;
                    }
                }
                if ($j > $i + 1) {
                    try {
                        $unique = array_values(array_unique($ids));
                        $values = $this->executeReferenceIdQuery($item['resource_key'], $context, null, $unique, true);
                        $result = $this->referenceQuerySuccess(array_intersect_key($values, array_flip($unique)), ['ids' => []]);
                    } catch (Exception $error) {
                        $result = $this->referenceQueryException($error);
                    }
                    for (; $i < $j; $i++) {
                        $results[] = $result;
                    }
                    continue;
                }
            }
            $groups = [];
            if ($sharedFailure && ! $context->includeProtectedValues && $context->effectiveThrough !== null
                && $this->referenceQuerySupports('resolveMany') && $this->referenceQuerySupports('resolveManyGrouped')) {
                for ($j = $i; $j < $count; $j++) {
                    $next = $requests[$j];
                    $scope = $next['context'];
                    $ids = $next['options']['ids'] ?? null;
                    // A grouped request has one schema mode. Keep plain reads independent of filtered groups.
                    if ($providerContext[$j] !== $providerContext[$i]
                        || (! $providerContext[$i] && $context->sort === null && ($scope->filters === []) !== ($context->filters === []))
                        || $next['resource_key'] !== $item['resource_key'] || ! $this->sameBatchScope($context, $scope)
                        || $scope->includeProtectedValues || $scope->effectiveThrough === null
                        || array_keys($next['options']) !== ['ids'] || ! is_array($ids) || $ids === [] || ! $this->validReferenceIds($ids)) {
                        break;
                    }
                    $groups['query-'.$j] = ['resource_ids' => $ids, 'as_of' => $scope->asOf,
                        'effective_through' => $scope->effectiveThrough, 'filters' => $scope->filters];
                }
            }
            $strictSingleGroup = count($groups) === 1 && ! $providerContext[$i]
                && ($context->filters !== [] || $context->sort !== null);
            if (count($groups) > 1 || $strictSingleGroup) {
                try {
                    $values = $this->executeReferenceGroupedQuery($item['resource_key'], $groups, $context, true, $providerContext[$i]);
                    foreach ($groups as $key => $_) {
                        $results[] = $this->referenceQuerySuccess($values[$key] ?? [], ['ids' => []]);
                    }
                } catch (Exception $error) {
                    foreach ($groups as $_) {
                        $results[] = $this->referenceQueryException($error);
                    }
                }
                $i += count($groups);
                continue;
            }

            // A plain search has no provider flag. Each side must still opt in to its own context filters.
            if ($i + 1 < $count && method_exists($this, 'canCombineReferenceSearches') && $this->canCombineReferenceSearches()) {
                $next = $requests[$i + 1];
                $schemaPages = $this->isSchemaPage($item['options']) && $this->isSchemaPage($next['options'])
                    && $item['resource_key'] === $next['resource_key'] && $this->referenceQuerySupports('searchPage')
                    && method_exists($this, 'supportsSchemaPageBatch') && $this->supportsSchemaPageBatch();
                $plain = ($providerContext[$i] || ($context->filters === [] && $context->sort === null))
                    && ($providerContext[$i + 1] || ($next['context']->filters === [] && $next['context']->sort === null))
                    && ($providerContext[$i] === $providerContext[$i + 1]
                        || ($this->isSimpleBatchSearch($item['options']) && $this->isSimpleBatchSearch($next['options'])));
                $pair = $schemaPages || $plain ? $this->referenceTransportPair($item, $next, $schemaPages) : null;
                if ($pair !== null) {
                    array_push($results, ...$pair);
                    $i += 2;
                    continue;
                }
            }

            $options = $item['options'];
            if ($providerContext[$i]) {
                $options['_provider_filters'] = true;
            }
            $results[] = $this->runReferenceQuery($item['resource_key'], $context, $options);
            $i++;
        }

        $successful = count(array_filter($results, static fn (array $result): bool => $result['status'] === 'success'));

        return [
            'status' => $successful === count($results) ? 'success' : ($successful === 0 ? 'error' : 'partial'),
            'data' => $results,
            'page' => null,
            'error' => null,
        ];
    }

    /** A pair shares transport only. Each response keeps its own status and context. */
    private function referenceTransportPair(array $first, array $second, bool $schemaPages): ?array
    {
        $context = $first['context'];
        $other = $second['context'];
        if ($context->includeProtectedValues || $other->includeProtectedValues || ! $this->sameBatchScope($context, $other)) {
            return null;
        }

        $pair = [$first, $second];
        try {
            if ($schemaPages) {
                $rows = $this->executeSchemaPageBatch($pair);
            } elseif ($this->isSimpleBatchSearch($first['options']) && $this->isSimpleBatchSearch($second['options'])
                && $this->referenceQuerySupports('search') && $this->referenceQuerySupports('searchBatch')) {
                $rows = $this->executeReferenceBatchSearch($pair);
            } elseif (method_exists($this, 'supportsReferenceIdBatch') && $this->supportsReferenceIdBatch()
                && $this->referenceQuerySupports('resolveMany')) {
                foreach ($pair as $request) {
                    $ids = $request['options']['ids'] ?? null;
                    if (count($request['options']) !== 1 || ! is_array($ids) || $ids === []
                        || count($ids) > 100 || ! $this->validReferenceIds($ids)) {
                        return null;
                    }
                }
                $rows = $this->executeReferenceBatchIds($pair);
            } else {
                return null;
            }

            return $this->referenceBatchResults($rows, $pair);
        } catch (Exception $error) {
            return array_fill(0, 2, $this->referenceQueryException($error));
        }
    }

    private function referenceBatchResults(array $rows, array $requests): array
    {
        $results = [];
        foreach ($rows as $index => $row) {
            $results[] = $row['status'] === 200
                ? $this->referenceQuerySuccess($row['result'], $requests[$index]['options'])
                : $this->referenceQueryError($row['code'] ?? LaravelQueryFailure::statusCode($row['status']), $row['status']);
        }
        return $results;
    }

    private function referenceQuerySuccess(ResolvedResourceReference|ResourceReferencePage|array|null $value, array $options): array
    {
        $paged = array_key_exists('page', $options) || array_key_exists('per_page', $options)
            || (array_key_exists('from', $options) && ! array_key_exists('queries', $options));
        if ($value === null && $paged) {
            // A null page can mean unsupported or unavailable; the old contract cannot distinguish them.
            return $this->referenceQueryError('PAGE_UNAVAILABLE');
        }
        $page = $value instanceof ResourceReferencePage ? [
            'number' => $value->currentPage, 'last' => $value->lastPage,
            'perPage' => $value->perPage, 'total' => $value->total,
            'hasMore' => $value->currentPage < $value->lastPage,
        ] : null;
        $data = $value instanceof ResourceReferencePage ? $value->items
            : ($value instanceof ResolvedResourceReference ? [$value] : ($value === null ? [] : array_values($value)));

        return ['status' => 'success', 'data' => $data, 'page' => $page, 'error' => null];
    }

    private function referenceQueryException(Exception $error): array
    {
        if ($error instanceof ReferenceQueryFailure) {
            $allowed = ['INVALID_ARGUMENT', 'INVALID_BATCH', 'INVALID_QUERY', 'UNAUTHENTICATED', 'UNSUPPORTED_IMPLEMENTATION',
                'PROTECTED_VALUES_UNAVAILABLE', 'PAGE_UNAVAILABLE', 'COMPLETE_RANGE_UNAVAILABLE', 'UPSTREAM_AUTHENTICATION_FAILED', 'FORBIDDEN',
                'NOT_FOUND', 'TIMEOUT', 'TOO_LARGE', 'RATE_LIMITED', 'QUERY_FAILED', ...array_keys(LaravelQueryFailure::RUNTIME_STATUS)];
            if (! in_array($error->queryCode, $allowed, true)
                || ($error->httpStatus !== null && ($error->httpStatus < 400 || $error->httpStatus > 599))) {
                return $this->referenceQueryError('QUERY_FAILED');
            }

            return $this->referenceQueryError($error->queryCode, $error->httpStatus);
        }
        if ($error instanceof UnsupportedReferenceQuery) {
            return $this->referenceQueryError('UNSUPPORTED_IMPLEMENTATION');
        }

        return $this->referenceQueryError(...LaravelQueryFailure::forQuery($error));
    }

    private function referenceQueryError(string $code, ?int $httpStatus = null): array
    {
        return ['status' => 'error', 'data' => [], 'page' => null,
            'error' => ['code' => $code, 'httpStatus' => $httpStatus === 401 && $code === 'UPSTREAM_AUTHENTICATION_FAILED' ? 502 : $httpStatus]];
    }

    private function assertReferenceQuerySupported(string $method): void
    {
        if (! $this->referenceQuerySupports($method)) {
            throw new UnsupportedReferenceQuery;
        }
    }

    private function referenceQuerySupports(string $method): bool
    {
        return ! method_exists($this, 'supportsReferenceQueryOperation') || $this->supportsReferenceQueryOperation($method);
    }

    private function validReferenceIds(array $ids): bool
    {
        foreach ($ids as $id) {
            if (! is_string($id) || $id === '' || mb_strlen($id) > 255) {
                return false;
            }
        }

        return true;
    }

    private function sameReferenceDate(?DateTimeImmutable $a, ?DateTimeImmutable $b): bool
    {
        // Owners may select by local calendar date, even when two instants are equal.
        return $a === $b || ($a == $b && $a?->getTimezone()->getName() === $b?->getTimezone()->getName());
    }

    private function sameBatchScope(ResourceReferenceResolutionContext $a, ResourceReferenceResolutionContext $b): bool
    {
        return $a->actor === $b->actor && $a->legalEntity === $b->legalEntity
            && $a->operatingUnit === $b->operatingUnit && $a->purpose === $b->purpose && $a->sort === $b->sort;
    }

    private function isSchemaPage(array $options): bool
    {
        return ($options['_query_schema'] ?? false) === true && is_string($options['search'] ?? null)
            && is_int($options['page'] ?? null) && is_int($options['per_page'] ?? null) && count($options) === 4;
    }

    private function isSimpleBatchSearch(array $options): bool
    {
        return array_diff(array_keys($options), ['search', 'limit']) === [] && is_string($options['search'] ?? null);
    }
}
