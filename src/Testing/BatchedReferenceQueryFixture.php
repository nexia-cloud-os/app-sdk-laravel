<?php

declare(strict_types=1);

namespace Nexia\Testing;

/** Host supporting paired searches and grouped ID reads. */
abstract class BatchedReferenceQueryFixture extends ReferenceQueryFixture
{
    final protected function canCombineReferenceSearches(): bool
    {
        return true;
    }

    final protected function executeReferenceBatchSearch(array $pair): array
    {
        return $this->batchMatches(array_map(static fn ($item) => [
            'resource_key' => $item['resource_key'], 'context' => $item['context'],
            'query' => $item['options']['search'], 'limit' => $item['options']['limit'] ?? 25,
        ], $pair));
    }

    abstract public function batchMatches(array $searches): array;

    abstract public function groupedRecords(string $key, array $groups, \Nexia\ResourceReference\ResourceReferenceResolutionContext $context): array;
}
