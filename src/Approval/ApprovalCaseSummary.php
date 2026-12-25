<?php

declare(strict_types=1);

namespace Nexia\Approval;

use Nexia\ResourceReference\ResourceRef;

/** Read-only approval case fields safe to return across an App boundary. */
final readonly class ApprovalCaseSummary
{
    public function __construct(
        public int|string $key,
        public string $publicId,
        public string $state,
        public ResourceRef $resourceRef,
        public string $bindingKey,
        public string $bindingVersion,
        public string $bindingAppKey,
        public string $bindingResourceKey,
        public string $bindingActionKey,
        public string $resourceVersion,
        public string $outcomeSource = 'human',
        public ?string $policyKey = null,
        public ?int $policyVersion = null,
        public ?string $documentFingerprint = null,
        /** ISO 8601 completion time, when supplied by a compatible host. */
        public ?string $completedAt = null,
    ) {}

    public function __wakeup(): void
    {
        if (! array_key_exists('completedAt', get_object_vars($this))) {
            $this->completedAt = null;
        }
    }
}
