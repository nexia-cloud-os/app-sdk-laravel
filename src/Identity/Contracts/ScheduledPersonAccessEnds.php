<?php

declare(strict_types=1);

namespace Nexia\Identity\Contracts;

/** Host-owned, revocable authorization for ending access to one company on a future date. */
interface ScheduledPersonAccessEnds
{
    /** Repeating an identical reservation returns the same opaque identifier. */
    public function reserve(Actor $actor, string $personPartyPublicId, int|string $legalEntityKey,
        string $sourceReference, string $effectiveOn, string $workKey): string;

    /** A cancelled reservation cannot be executed or reopened by a replay. */
    public function cancel(Actor $actor, string $reservationId): void;

    /**
     * Execute from the reserved scheduled work after rechecking the source workflow.
     * The host validates the installation, date and current authority of the reserving user.
     *
     * @return array{status:string,user_public_id:?string,revoked_grants:int}
     */
    public function execute(string $reservationId): array;

    /** Scheduled work only. The host deduplicates terminal failures per reservation. */
    public function reportFailure(string $reservationId): void;

    /** @return 'restored'|'review_required'|'cancelled' */
    public function reverse(Actor $actor, string $reservationId, string $reason): string;
}
