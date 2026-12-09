<?php

declare(strict_types=1);

namespace Nexia\Identity\Contracts;

use Nexia\ResourceReference\ResourceRef;

/** Core-owned protected person data for an authorized legal-entity resource. */
interface PersonGenderProfiles
{
    /**
     * IDs identify resources owned by the calling App. Missing IDs are outside the resolved scope.
     *
     * @param list<string> $resourceIds
     * @return array{required: bool, derive_from_national_id: bool, genders: array<string, 'MALE'|'FEMALE'|null>}
     */
    public function read(
        Actor $actor,
        string $legalEntityPublicId,
        string $resourceKey,
        array $resourceIds,
        ?string $approvedChange = null,
    ): array;

    /**
     * Explicit updates compare with the protected value the editor saw.
     * Derivation fills only an empty value when allowed for the legal entity.
     */
    public function update(
        Actor $actor,
        string $legalEntityPublicId,
        ResourceRef $subject,
        ?string $gender,
        ?string $expectedGender,
        bool $derive = false,
        ?string $approvedChange = null,
    ): ?string;
}
