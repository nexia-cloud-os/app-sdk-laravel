<?php

declare(strict_types=1);

namespace Nexia\ResourceReference;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use Nexia\Laravel\Support\LaravelQueryFailure;
use Nexia\ResourceReference\Contracts\ResourceReferenceQueries;
use RuntimeException;
use Throwable;

/** Existing Resource Reference wire contract over a host-owned bounded transport. */
readonly class TransportResourceReferences implements ResourceReferenceQueries
{
    use ResourceReferenceQuerySupport;

    /** Legacy subclass overrides must explicitly opt in before standard dispatch bypasses them. */
    protected function supportsReferenceQueryOperation(string $method): bool
    {
        static $declared = [];
        $key = static::class.'::'.$method;

        // A retired legacy method needs no override check. Subclass overrides still require opt-in.
        return $declared[$key] ??= ! method_exists($this, $method)
            || (new \ReflectionMethod($this, $method))->getDeclaringClass()->getName() === self::class;
    }

    /** The host may use the optional second callback to decode public snapshots once. */
    public function __construct(private Closure $send, private ?Closure $sendBatch = null) {}

    private function executeReferenceIdQuery(string $resourceKey, ResourceReferenceResolutionContext $context, ?string $resourceId, ?array $resourceIds, bool $standard = false): ResolvedResourceReference|array|null
    {
        if ($resourceIds === null) {
            $result = $this->standardRequest('resolve', $resourceKey, $context, ['resource_id' => $resourceId, 'standard_query' => true]);

            return $result === null ? null : $this->standardReference($result, $resourceKey, $context, $resourceId);
        }
        $references = [];
        foreach (array_chunk(array_values(array_unique($resourceIds)), 100) as $ids) {
            $result = $this->standardRequest('resolveMany', $resourceKey, $context, ['resource_ids' => $ids, 'standard_query' => true]);
            $references += $this->exactItems($result, $ids, $resourceKey, $context);
        }

        return $references;
    }

    /** @return array<array-key, ResolvedResourceReference> */
    private function exactItems(mixed $items, array $ids, string $resourceKey, ResourceReferenceResolutionContext $context): array
    {
        if (! is_array($items) || count($items) > count($ids)) {
            throw new RuntimeException('Invalid reference response.');
        }
        $requested = array_fill_keys($ids, true);
        foreach ($items as $id => $snapshot) {
            if (! isset($requested[$id])) {
                throw new RuntimeException('Unexpected reference ID.');
            }
            $items[$id] = $this->standardReference($snapshot, $resourceKey, $context, (string) $id);
        }

        return $items;
    }

    private function executeReferenceGroupedQuery(string $resourceKey, array $groups, ResourceReferenceResolutionContext $context, bool $standard = false, bool $providerFilters = false): array
    {
        $result = [];
        $batch = [];
        $count = 0;
        $strict = ! $providerFilters && ($context->sort !== null
            || array_filter($groups, static fn (array $group): bool => ($group['filters'] ?? []) !== []) !== []);
        $flush = function () use ($resourceKey, $context, $strict, &$batch, &$count, &$result): void {
            if ($batch === []) {
                return;
            }
            $received = $this->request($strict ? 'resolveManyGroupedWithSchema' : 'resolveManyGrouped', $resourceKey, $context, ['groups' => $batch, 'standard_query' => true]);
            if (! is_array($received)) {
                throw new RuntimeException('Invalid grouped reference response.');
            }
            foreach ($received as $key => $items) {
                if (! isset($batch[$key]) || ! is_array($items)) {
                    throw new RuntimeException('Invalid grouped reference response.');
                }
                $requested = array_fill_keys($batch[$key]['resource_ids'], true);
                $asOf = (new DateTimeImmutable($batch[$key]['as_of']))->format('U.u');
                foreach ($items as $id => $snapshot) {
                    if (! isset($requested[$id])) {
                        throw new RuntimeException('Unexpected grouped reference.');
                    }
                    $reference = $this->standardReference($snapshot, $resourceKey, null, (string) $id);
                    if ($reference->asOf->format('U.u') !== $asOf) {
                        throw new RuntimeException('Invalid grouped reference.');
                    }
                    $result[$key][$id] = $reference;
                }
            }
            $batch = [];
            $count = 0;
        };
        $pending = [];
        foreach ($groups as $key => $group) {
            if (! is_string($key) || $key === '' || mb_strlen($key) > 80 || ! is_array($group)
                || ! is_array($group['resource_ids'] ?? null)
                || ! ($group['as_of'] ?? null) instanceof DateTimeImmutable
                || (isset($group['effective_through']) && ! $group['effective_through'] instanceof DateTimeImmutable)) {
                throw new InvalidArgumentException('Invalid grouped reference selector.');
            }
            $asOf = $group['as_of'];
            $through = $group['effective_through'] ?? $asOf;
            $filters = $group['filters'] ?? $context->filters;
            new ResourceReferenceResolutionContext($context->legalEntity, $context->actor, $asOf, $context->purpose,
                $context->operatingUnit, effectiveThrough: $through, filters: $filters);
            foreach ($group['resource_ids'] as $id) {
                if (! is_string($id) || $id === '' || mb_strlen($id) > 255) {
                    throw new InvalidArgumentException('Reference IDs must be bounded strings.');
                }
            }
            $chunks = array_chunk(array_values(array_unique($group['resource_ids'])), 100);
            if ($chunks !== []) {
                $pending[$key] = ['chunks' => $chunks, 'index' => 0, 'as_of' => $asOf->format(DATE_ATOM),
                    'effective_through' => $through->format(DATE_ATOM), 'filters' => $filters];
            }
        }
        while ($pending !== []) {
            foreach ($pending as $key => $selection) {
                $chunk = $selection['chunks'][$selection['index']];
                if (count($batch) >= 31 || $count + count($chunk) > 400 || isset($batch[$key])) {
                    $flush();
                }
                $batch[$key] = ['resource_ids' => $chunk, 'as_of' => $selection['as_of'],
                    'effective_through' => $selection['effective_through'], 'filters' => $selection['filters']];
                $count += count($chunk);
                if (++$pending[$key]['index'] === count($selection['chunks'])) {
                    unset($pending[$key]);
                }
            }
        }
        $flush();

        $ordered = [];
        foreach ($groups as $key => $_) {
            if (isset($result[$key])) {
                $ordered[$key] = $result[$key];
            }
        }

        return $ordered;
    }

    private function canCombineReferenceSearches(): bool
    {
        return $this->sendBatch !== null;
    }

    /** @return list<array{status:int, result?:array<string, ResolvedResourceReference>}> */
    private function executeReferenceBatchIds(array $requests): array
    {
        $bodies = [];
        foreach ($requests as $item) {
            $bodies[] = $this->body('resolveMany', $item['resource_key'], $item['context'], [
                'resource_ids' => array_values(array_unique($item['options']['ids'])), 'standard_query' => true,
            ]);
        }
        return $this->decodeBatch($bodies, function (array $result, int $index) use ($requests, $bodies): array {
            $body = $bodies[$index];
            return $this->exactItems($result['result'] ?? null, $body['resource_ids'], $body['resource_key'], $requests[$index]['context']);
        });
    }

    /** Reject a mismatched envelope, then decode independent replies separately. */
    private function decodeBatch(array $bodies, Closure $decode): array
    {
        $results = ($this->sendBatch)($bodies);
        if (! is_array($results) || ! array_is_list($results) || count($results) !== count($bodies)) {
            throw new RuntimeException('Invalid batch reference response.');
        }
        foreach ($results as $index => $row) {
            try {
                $results[$index] = $this->decodeBatchRow($row, $index, $decode);
            } catch (RuntimeException|InvalidArgumentException) {
                $results[$index] = ['status' => null, 'code' => 'QUERY_FAILED'];
            }
        }

        return $results;
    }

    private function decodeBatchRow(mixed $result, int $index, Closure $decode): array
    {
        if (! is_array($result) || ! is_int($result['status'] ?? null)
            || ($result['status'] !== 200 && ($result['status'] < 400 || $result['status'] > 599))) {
            throw new RuntimeException('Invalid batch reference response.');
        }
        if ($result['status'] !== 200) {
            $code = $result['code'] ?? null;
            if ($code !== null && (! is_string($code) || (LaravelQueryFailure::RUNTIME_STATUS[$code] ?? null) !== $result['status'])) {
                throw new RuntimeException('Invalid batch reference failure.');
            }
            return $code === null ? ['status' => $result['status']] : ['status' => $result['status'], 'code' => $code];
        }
        return ['status' => 200, 'result' => $decode($result, $index)];
    }

    private function executeSchemaPageBatch(array $requests): array
    {
        $bodies = [];
        foreach ($requests as $item) {
            $options = $item['options'];
            $bodies[] = $this->body('searchPageWithSchema', $item['resource_key'], $item['context'], [
                'query' => $options['search'], 'page' => $options['page'], 'per_page' => $options['per_page'], 'standard_query' => true,
            ]);
        }

        return $this->decodeBatch($bodies, function (array $row, int $index) use ($requests): ?ResourceReferencePage {
            $item = $requests[$index];
            return $this->standardPage($row['result'] ?? null, $item['resource_key'], $item['context'],
                $item['options']['page'], min($item['options']['per_page'], 100));
        });
    }

    private function executeReferenceBatchSearch(array $searches): array
    {
        $bodies = [];
        foreach ($searches as $search) {
            $options = $search['options'];
            $bodies[] = $this->body('search', $search['resource_key'], $search['context'],
                ['query' => $options['search'], 'limit' => $options['limit'] ?? 25, 'standard_query' => true]);
        }

        return $this->decodeBatch($bodies, function (array $result, int $index) use ($searches): array {
            $search = $searches[$index];
            return $this->searchItems($result['result'] ?? null, $search['resource_key'], $search['context'], $search['options']['limit'] ?? 25);
        });
    }

    /** @return list<ResolvedResourceReference> */
    private function searchItems(mixed $items, string $resourceKey, ResourceReferenceResolutionContext $context, int $limit): array
    {
        if (! is_array($items) || ! array_is_list($items) || count($items) > $limit) {
            throw new RuntimeException('Invalid reference search response.');
        }
        $seen = [];
        foreach ($items as $index => $snapshot) {
            $reference = $this->standardReference($snapshot, $resourceKey, $context);
            if (isset($seen[$reference->resourceId])) {
                throw new RuntimeException('Duplicate reference search result.');
            }
            $seen[$reference->resourceId] = true;
            $items[$index] = $reference;
        }

        return $items;
    }

    private function executeReferenceSearchQuery(string $resourceKey, ResourceReferenceResolutionContext $context, string $query, ?int $page, ?int $perPage, ?int $limit, bool $standard = false, bool $strictSchema = false): ResourceReferencePage|array|null
    {
        if ($page !== null) {
            return $this->standardPage($this->request($strictSchema ? 'searchPageWithSchema' : 'searchPage', $resourceKey, $context,
                ['query' => $query, 'page' => $page, 'per_page' => $perPage, 'standard_query' => true]),
                $resourceKey, $context, $page, min($perPage, 100));
        }
        $result = $this->request('search', $resourceKey, $context, ['query' => $query, 'limit' => $limit, 'standard_query' => true]);
        return $this->searchItems($result, $resourceKey, $context, $limit);
    }

    private function executeReferenceEffectiveRangeQuery(string $resourceKey, array $queries, DateTimeImmutable $from, DateTimeImmutable $until, ResourceReferenceResolutionContext $context, int $limit, bool $standard = false): array
    {
        foreach ($queries as $query) {
            if (! is_string($query) || mb_strlen($query) > 160) {
                throw new InvalidArgumentException('Effective-range queries must be strings of at most 160 characters.');
            }
        }
        if ($limit < 1 || $limit > 100000 || $from > $until) {
            throw new InvalidArgumentException('Invalid effective-range search bounds.');
        }
        $result = [];
        foreach (array_chunk(array_values(array_unique($queries)), 100) as $chunk) {
            $snapshots = $this->request('searchEffectiveRange', $resourceKey, $context, [
                'queries' => $chunk, 'from' => $from->format(DATE_ATOM), 'until' => $until->format(DATE_ATOM), 'limit' => $limit, 'standard_query' => true,
            ]);
            if (! is_array($snapshots) || ! array_is_list($snapshots) || count($snapshots) > $limit) {
                throw new RuntimeException('Invalid effective-range response.');
            }
            foreach ($snapshots as $snapshot) {
                $reference = $this->standardReference($snapshot, $resourceKey, null);
                $key = json_encode([$reference->appKey, $reference->resourceKey, $reference->resourceId,
                    $reference->asOf->format(DATE_ATOM)], JSON_THROW_ON_ERROR);
                $result[$key] ??= $reference;
                if (count($result) >= $limit) {
                    return array_values($result);
                }
            }
        }

        return array_values($result);
    }

    /** Older batch transports accept searches only. */
    protected function effectiveRangePageBatchLimit(): int
    {
        return 0;
    }

    private function executeRangePageBatch(array $requests): array
    {
        $bodies = [];
        foreach ($requests as $item) {
            $options = $item['options'];
            $bodies[] = $this->body('searchEffectiveRangePage', $item['resource_key'], $item['context'], [
                'from' => $options['from']->format(DATE_ATOM), 'until' => $options['until']->format(DATE_ATOM),
                'page' => $options['page'], 'per_page' => $options['per_page'], 'standard_query' => true,
            ]);
        }
        $rows = ($this->sendBatch)($bodies);
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) !== count($requests)) {
            throw new RuntimeException('Invalid batch reference response.');
        }

        $results = [];
        foreach ($requests as $i => $request) {
            $row = $rows[$i];
            $options = $request['options'];
            if (($row['status'] ?? null) !== 200 || ! array_key_exists('result', $row)) {
                throw new RuntimeException('Invalid effective-range response.');
            }
            $page = $this->standardPage($row['result'], $request['resource_key'], null, $options['page'], $options['per_page']);
            $results[] = $this->referenceQuerySuccess($page, $options);
        }

        return $results;
    }

    private function executeReferenceCompleteRangeQuery(string $resourceKey, array $queries, DateTimeImmutable $from, DateTimeImmutable $until, ResourceReferenceResolutionContext $context): ?array
    {
        $result = $this->request('searchCompleteEffectiveRange', $resourceKey, $context, [
            'queries' => $queries, 'from' => $from->format(DATE_ATOM), 'until' => $until->format(DATE_ATOM), 'standard_query' => true,
        ]);
        if ($result === null) {
            return null;
        }
        if (! is_array($result) || ! array_is_list($result) || count($result) > 1000) {
            throw new RuntimeException('Invalid complete effective-range response.');
        }
        $references = [];
        $seen = [];
        foreach ($result as $snapshot) {
            $reference = $this->standardReference($snapshot, $resourceKey, null);
            if (isset($seen[$reference->resourceId])) {
                throw new RuntimeException('Invalid complete effective-range reference.');
            }
            $seen[$reference->resourceId] = true;
            $references[] = $reference;
        }

        return $references;
    }

    private function executeReferenceEffectiveRangePageQuery(string $resourceKey, DateTimeImmutable $from, DateTimeImmutable $until, ResourceReferenceResolutionContext $context, int $page, int $perPage, bool $standard = false): ?ResourceReferencePage
    {
        return $this->standardPage($this->request('searchEffectiveRangePage', $resourceKey, $context, [
            'from' => $from->format(DATE_ATOM), 'until' => $until->format(DATE_ATOM), 'page' => $page, 'per_page' => $perPage, 'standard_query' => true,
        ]), $resourceKey, null, $page, $perPage);
    }

    public function authorized(string $resourceKey, ResourceReferenceResolutionContext $context): bool
    {
        return $this->boolean($this->request('authorized', $resourceKey, $context));
    }

    public function hasProvider(string $resourceKey): bool
    {
        return $this->boolean($this->request('hasProvider', $resourceKey));
    }

    private function boolean(mixed $value): bool
    {
        if (! is_bool($value)) {
            throw new RuntimeException('Invalid SDK read response.');
        }

        return $value;
    }

    private function standardPage(mixed $value, string $resourceKey, ?ResourceReferenceResolutionContext $context, int $page, int $perPage): ?ResourceReferencePage
    {
        if ($value === null) {
            return null;
        }
        if (! is_array($value) || ! is_array($value['items'] ?? null) || ! array_is_list($value['items'])
            || ! is_int($value['current_page'] ?? null) || $value['current_page'] !== $page
            || ! is_int($value['last_page'] ?? null) || ! is_int($value['per_page'] ?? null)
            || $value['per_page'] !== $perPage || ! is_int($value['total'] ?? null)) {
            throw new RuntimeException('Invalid reference page response.');
        }
        // Effective-range pages may contain several revisions of the same ID.
        $items = $context === null
            ? array_map(fn ($item) => $this->standardReference($item, $resourceKey, null), $value['items'])
            : $this->searchItems($value['items'], $resourceKey, $context, $perPage);
        try {
            return new ResourceReferencePage($items, $page, $value['last_page'], $perPage, $value['total']);
        } catch (InvalidArgumentException) {
            throw new RuntimeException('Invalid reference page response.');
        }
    }

    private function standardReference(mixed $snapshot, string $resourceKey, ?ResourceReferenceResolutionContext $context, ?string $resourceId = null): ResolvedResourceReference
    {
        if (! is_array($snapshot) && ! $snapshot instanceof ResolvedResourceReference) {
            throw new RuntimeException('Invalid reference response.');
        }
        $reference = $this->reference($snapshot, $context?->includeProtectedValues ?? false);
        // The wire carries whole seconds. A response with extra fractional time is not an exact match.
        $asOf = $context === null ? null : $context->asOf->format('U').'.000000';
        if ($reference->resourceKey !== $resourceKey || ($resourceId !== null && $reference->resourceId !== $resourceId)
            || ($asOf !== null && $reference->asOf->format('U.u') !== $asOf)) {
            throw new RuntimeException('Invalid reference response.');
        }

        return $reference;
    }

    private function reference(array|ResolvedResourceReference $snapshot, bool $includeProtectedValues = false): ResolvedResourceReference
    {
        try {
            if ($snapshot instanceof ResolvedResourceReference) {
                if ($snapshot->hasProtectedValues() && ! $includeProtectedValues) {
                    throw new RuntimeException;
                }

                return $snapshot;
            }
            $protected = array_key_exists('protected_values', $snapshot) ? $snapshot['protected_values'] : [];
            if (array_key_exists('protectedValues', $snapshot)
                || (array_key_exists('protected_values', $snapshot) && ! $includeProtectedValues)
                || ! is_array($protected)) {
                throw new RuntimeException;
            }
            unset($snapshot['protected_values']);
            $reference = ResolvedResourceReference::fromSnapshot($snapshot);
            if ($protected === []) {
                return $reference;
            }

            return new ResolvedResourceReference($reference->appKey, $reference->resourceKey, $reference->resourceId,
                $reference->display, $reference->href, $reference->fields, $reference->asOf,
                $reference->revision, $reference->state, protectedValues: $protected);
        } catch (Throwable) {
            throw new RuntimeException('Invalid SDK resource snapshot.');
        }
    }

    private function standardRequest(string $method, string $resource, ResourceReferenceResolutionContext $context, array $arguments): mixed
    {
        if (! $context->includeProtectedValues) {
            return $this->request($method, $resource, $context, $arguments);
        }

        return ($this->send)($this->body($method, $resource, $context, $arguments), fn ($snapshot) => $this->reference($snapshot, true));
    }

    private function request(string $method, string $resource, ?ResourceReferenceResolutionContext $context = null, array $arguments = []): mixed
    {
        return ($this->send)($this->body($method, $resource, $context, $arguments), $this->reference(...));
    }

    private function body(string $method, string $resource, ?ResourceReferenceResolutionContext $context = null, array $arguments = []): array
    {
        if ($context?->includeProtectedValues && ! in_array($method, ['resolve', 'resolveMany'], true)) {
            throw new RuntimeException('Protected values are available only for exact reference reads.');
        }
        $body = ['method' => $method, 'resource_key' => $resource, ...$arguments];
        if ($context?->includeProtectedValues) {
            $body['standard_query'] = true;
        }
        if ($context !== null) {
            $body['context'] = [
                'actor_public_id' => $context->actor->publicId(), 'legal_entity_public_id' => $context->legalEntity?->publicId(),
                'operating_unit_public_id' => $context->operatingUnit?->publicId(), 'as_of' => $context->asOf->format(DATE_ATOM),
                'purpose' => $context->purpose, 'filters' => $context->filters, 'sort' => $context->sort,
                'effective_through' => $context->effectiveThrough?->format(DATE_ATOM),
                ...($context->includeProtectedValues ? ['include_protected_values' => true] : []),
            ];
        }
        return $body;
    }

}
