<?php

declare(strict_types=1);

namespace Nexia\Foundation\Contracts;

/** Scheduled reconciliation of approved relationships after a sealed handover. */
interface WorkforceHandover
{
    public const READ = 'workforce.handover_relationships';

    public const LIMIT = 100;

    /**
     * Resume after the last public ID. Restart from null after a short page to pick up later edits.
     *
     * @return list<array{public_id:string,worker_public_id:string,relationship_kind:string,effective_from:string,effective_until:?string,status:string,employee_number:?string,lock_version:int,enrollment_employer?:string}>
     */
    public function relationships(string $capture, string $seal, ?string $after): array;
}
