<?php

declare(strict_types=1);

namespace Nexia\Organization;

/** Exact host-authorized organization targets; never a Legal Entity × Operating Unit product. */
final readonly class OrganizationTargetSet
{
    /** @param list<OrganizationTarget> $targets */
    public function __construct(public array $targets) {}

    public function filter(OrganizationTargetQuery $query): self
    {
        if ($query->isUnrestricted()) {
            return $this;
        }

        $entities = $query->legalEntityPublicIds === null ? null : array_fill_keys($query->legalEntityPublicIds, true);
        $units = $query->operatingUnitPublicIds === null ? null : array_fill_keys($query->operatingUnitPublicIds, true);

        return new self(array_values(array_filter(
            $this->targets,
            static fn (OrganizationTarget $target): bool => (
                $entities === null || isset($entities[strtolower($target->legalEntity->publicId())])
            ) && (
                $units === null || ($target->operatingUnit !== null && isset($units[strtolower($target->operatingUnit->publicId())]))
            ),
        )));
    }
}
