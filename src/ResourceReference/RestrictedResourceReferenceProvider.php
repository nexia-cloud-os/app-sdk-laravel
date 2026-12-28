<?php

declare(strict_types=1);

namespace Nexia\ResourceReference;

use LogicException;
use Nexia\ResourceReference\Contracts\ResourceReferenceResolutionContribution;

/** A dedicated candidate projection. Only a runtime that verifies the caller binding may dispatch it. */
abstract class RestrictedResourceReferenceProvider implements ResourceReferenceResolutionContribution
{
    /** Return the dedicated resource descriptor key. */
    abstract protected function key(): string;

    final public function resourceKey(): string
    {
        // Runtimes predating restricted reads discover providers by this key and dispatch by interface.
        foreach (class_implements($this) as $contract) {
            if (is_subclass_of($contract, ResourceReferenceResolutionContribution::class)) {
                throw new LogicException('Restricted providers cannot implement other Resource Reference contributions.');
            }
        }

        return $this->key();
    }

    /** Ordinary ID lookup, including legacy bulk fallback, never returns candidate data. */
    final public function resolve(string $resourceId, ResourceReferenceResolutionContext $context): ?ResolvedResourceReference
    {
        return null;
    }

    /**
     * Declare a stable rule for each allowed consumer purpose. All fields belong to the descriptor.
     * Use a candidate filter other than "id", which selects ordinary ID lookup in the SDK.
     *
     * @return non-empty-array<string, array{
     *     permission: string,
     *     population: 'legal_entity'|'operating_unit',
     *     filter: string,
     *     fields: list<string>
     * }>
     */
    abstract public function restrictedReads(): array;

    /** Verify the declared permission and population for this actor and exact organization scope. */
    abstract public function authorized(ResourceReferenceResolutionContext $context): bool;

    /**
     * Apply owner row policy before projecting and counting. Return each visible ID once, with
     * display equal to the ID, only declared scalar or null fields and no links or protected values.
     *
     * @param non-empty-list<string> $ids Up to 50 unique candidate IDs.
     */
    abstract public function resolveCandidates(array $ids, ResourceReferenceResolutionContext $context): ResourceReferencePage;
}
