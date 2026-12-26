<?php

declare(strict_types=1);

namespace Nexia\Testing;

use DateTimeImmutable;
use Nexia\ResourceReference\ResourceReferencePage;
use Nexia\ResourceReference\ResourceReferenceQuerySupport;
use Nexia\ResourceReference\ResourceReferenceResolutionContext as Context;
use Nexia\ResourceReference\ResolvedResourceReference;

/** Test host for owner replies. Keep the real SDK selector, scope and batch validation. */
trait ReadsReferenceSelectors
{
    use ResourceReferenceQuerySupport {
        query as final;
        queryBatch as final;
    }

    private function executeReferenceIdQuery(string $key, Context $context, ?string $id, ?array $ids): ResolvedResourceReference|array|null
    {
        return $ids === null ? $this->record($key, $id, $context) : $this->records($key, $ids, $context);
    }

    private function executeReferenceSearchQuery(string $key, Context $context, string $query, ?int $page, ?int $size, ?int $limit): ResourceReferencePage|array|null
    {
        return $page === null
            ? $this->matches($key, $query, $context, $limit)
            : $this->matchPage($key, $query, $context, $page, $size);
    }

    private function executeReferenceGroupedQuery(string $key, array $groups, Context $context): array
    {
        if ($this instanceof BatchedReferenceQueryFixture) {
            return $this->groupedRecords($key, $groups, $context);
        }

        $results = [];
        foreach ($groups as $id => $group) {
            $scope = new Context($context->legalEntity, $context->actor, $group['as_of'], $context->purpose,
                $context->operatingUnit, $context->includeProtectedValues, $group['effective_through'] ?? null,
                $group['filters'] ?? $context->filters, $context->sort);
            $results[$id] = $this->records($key, $group['resource_ids'], $scope);
        }

        return $results;
    }

    private function executeReferenceCompleteRangeQuery(string $key, array $queries, DateTimeImmutable $from, DateTimeImmutable $until, Context $context): ?array
    {
        return $this->completeRange($key, $queries, $from, $until, $context);
    }

    private function executeReferenceEffectiveRangeQuery(string $key, array $queries, DateTimeImmutable $from, DateTimeImmutable $until, Context $context, int $limit): array
    {
        return $this->rangeMatches($key, $queries, $from, $until, $context, $limit);
    }

    private function executeReferenceEffectiveRangePageQuery(string $key, DateTimeImmutable $from, DateTimeImmutable $until, Context $context, int $page, int $size): ?ResourceReferencePage
    {
        return $this->rangePage($key, $from, $until, $context, $page, $size);
    }
}
