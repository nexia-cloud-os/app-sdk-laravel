<?php

declare(strict_types=1);

namespace Nexia\Foundation;

use DateTimeImmutable;
use Nexia\Identity\Contracts\Actor;
use Nexia\Organization\Contracts\LegalEntity;
use Nexia\ResourceReference\Contracts\ResourceReferences;
use Nexia\ResourceReference\ResourceReferenceResolutionContext;

/** Resolve dated assignment references in batches, omitting unavailable or mismatched identities. */
final class WorkforceAssignments
{
    public const KEY = 'core.worker_assignment';

    /**
     * @param array<int|string, array{id:string, from:DateTimeImmutable, through?:DateTimeImmutable}> $requests
     * @return array<int|string, array>
     */
    public static function resolve(ResourceReferences $references, Actor $actor, LegalEntity $entity, string $purpose, array $requests): array
    {
        $groups = [];
        foreach ($requests as $index => $item) {
            $groups[$item['from']->format('Y-m-d').'|'.($item['through'] ?? $item['from'])->format('Y-m-d')][$index] = $item;
        }
        $result = [];
        foreach ($groups as $items) {
            $first = reset($items);
            $context = new ResourceReferenceResolutionContext($entity, $actor, $first['from'], $purpose,
                effectiveThrough: $first['through'] ?? null);
            $resolved = $references->resolveMany(self::KEY, array_values(array_unique(array_column($items, 'id'))), $context);
            foreach ($items as $index => $item) {
                $ref = $resolved[$item['id']] ?? null;
                if ($ref?->appKey === 'core' && $ref->resourceKey === self::KEY && $ref->resourceId === $item['id']
                    && ($ref->fields['legal_entity_public_id'] ?? null) === $entity->publicId()) {
                    $result[$index] = $ref->reference();
                }
            }
        }

        return $result;
    }
}
