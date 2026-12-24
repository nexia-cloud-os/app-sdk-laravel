<?php

declare(strict_types=1);

namespace Nexia\Laravel\Database\Contracts;

/** Core owns the writer's source-IP policy and asynchronous network reconciliation. */
interface ExternalDatabaseWriterNetworkAccess
{
    /**
     * Actor reads on supporting hosts include writer_status for account issuance only.
     * While queued or provisioning, writer_idle_seconds measures time since the
     * last writer update, including network edits. It does not prove failure.
     * Check status($handle) separately for connection readiness.
     *
     * @return array{enabled:bool,addresses:list<string>,revision:int,applied:bool,observed_ip:?string,writer_status?:'pending'|'provisioning'|'ready'|'needs_review',writer_idle_seconds?:int}
     */
    public function network(string $handle): array;

    /**
     * Replace this writer's public IPv4 addresses; an empty list revokes all access.
     * @param list<string> $addresses
     * @return array{enabled:bool,addresses:list<string>,revision:int,applied:bool,observed_ip:?string}
     */
    public function setNetwork(string $handle, array $addresses, int $expectedRevision): array;
}
