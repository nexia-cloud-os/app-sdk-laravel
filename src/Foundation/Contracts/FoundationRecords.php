<?php

declare(strict_types=1);

namespace Nexia\Foundation\Contracts;

use Nexia\Identity\Contracts\Actor;

/** Only operations admitted by the current installation, signed request and actor are available. */
interface FoundationRecords
{
    /** @return array{public_id: string, revision: string} */
    public function create(Actor $actor, string $resourceKey, ?string $legalEntityPublicId, array $attributes, string $requestId): array;

    /** @return array{public_id: string, revision: string} */
    public function update(Actor $actor, string $resourceKey, string $legalEntityPublicId, string $publicId, string $revision, array $attributes, string $requestId): array;

    public function map(Actor $actor, string $resourceKey, string $legalEntityPublicId, string $externalId, string $publicId): string;

    public function register(Actor $actor, string $resourceKey, string $legalEntityPublicId, string $externalId, array $attributes): string;
}
