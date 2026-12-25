<?php

declare(strict_types=1);

namespace Nexia\Approval;

use InvalidArgumentException;

/** A scoped instruction for the App's declared, idempotent finalization work handler. */
final readonly class ApprovalSubmissionDelivery
{
    public function __construct(
        public string $submissionId,
        public string $outcome,
        public ?string $casePublicId = null,
        public ?CurrentBoundApprovalResult $currentResult = null,
    ) {
        if (! in_array($outcome, ['commit', 'release'], true)
            || ($outcome === 'commit') !== ($casePublicId !== null)
            || ($currentResult !== null && ($outcome !== 'commit' || $currentResult->case->publicId !== $casePublicId))) {
            throw new InvalidArgumentException('Invalid approval submission delivery.');
        }
    }

    /** Keep deliveries without a bound result readable by pre-result workers. */
    public function __serialize(): array
    {
        $data = get_object_vars($this);
        if (! isset($data['currentResult'])) {
            unset($data['currentResult']);
        }

        return $data;
    }

    public function __wakeup(): void
    {
        if (! array_key_exists('currentResult', get_object_vars($this))) {
            $this->currentResult = null;
        }
    }
}
