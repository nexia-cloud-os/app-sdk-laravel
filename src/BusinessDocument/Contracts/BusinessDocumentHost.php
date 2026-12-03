<?php

declare(strict_types=1);

namespace Nexia\BusinessDocument\Contracts;

use Nexia\Identity\Contracts\Actor;
use Nexia\ResourceReference\ResourceRef;

/** Submit an issuance for a type contributed by the calling App. */
interface BusinessDocumentHost
{
    /** @return array{id: string, status: string, download_url: ?string} */
    public function request(
        Actor $actor,
        string $typeKey,
        string $legalEntityId,
        ResourceRef $source,
        string $idempotencyKey,
        ?string $templateId = null,
        ?string $purpose = null,
        ?string $recipient = null,
        ?string $purposeDetail = null,
    ): array;

    /** @return array{id: string, status: string, download_url: ?string} */
    public function status(Actor $actor, string $issuanceId): array;
}
