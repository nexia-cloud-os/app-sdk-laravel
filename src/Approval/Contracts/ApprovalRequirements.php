<?php

declare(strict_types=1);

namespace Nexia\Approval\Contracts;

use Nexia\Approval\ApprovalBindingAvailability;
use Nexia\Organization\Contracts\LegalEntity;

/** Tenant operation requirements. Approval-line selection is a separate concern. */
interface ApprovalRequirements
{
    /**
     * Resolve a company override, preserving the App's existing conditional rule
     * when no override exists. Capture this result with submission evidence;
     * never reevaluate an already submitted request during outcome handling.
     */
    public function required(string $bindingKey, int|string|null $legalEntityKey, bool $default, ?string $contextKey = null): bool;

    /**
     * Resolves the published template a Legal Entity would file this binding
     * with, preferring a Legal Entity-scoped template over a tenant-wide one.
     */
    public function availabilityFor(string $bindingKey, ?LegalEntity $legalEntity): ApprovalBindingAvailability;
}
