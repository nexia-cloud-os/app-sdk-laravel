<?php

declare(strict_types=1);

namespace Nexia\Foundation\Contracts;

use Nexia\Identity\Contracts\Actor;

/** @deprecated Use FoundationRecords::map() or FoundationRecords::register() with core.foundation_item. */
interface ItemPublications
{
    /** Link a new external ID to an existing item available to the selected legal entity. Returns the shared item public ID. */
    public function map(Actor $actor, string $legalEntityPublicId, string $externalId, string $itemPublicId): string;

    /** Register a new shared item and link the external ID. Repeating the same registration returns its shared item public ID. */
    public function register(Actor $actor, string $legalEntityPublicId, string $externalId, string $code, string $name,
        string $baseUnitPublicId, string $trackingMode = 'none'): string;
}
