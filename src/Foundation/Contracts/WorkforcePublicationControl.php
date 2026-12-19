<?php

declare(strict_types=1);

namespace Nexia\Foundation\Contracts;

/** Only for the scheduled publisher of an explicitly bound workforce source. */
interface WorkforcePublicationControl
{
    public const OPERATION = 'workforce.control';

    /** @return array{request:string,capture:string,action:'inspect'|'capture'|'publish'|'pause',date:string}|null */
    public function pending(): ?array;

    /** @param array<string,int> $counts Aggregate diagnostics only, never row data. */
    public function complete(string $request, bool $accepted, array $counts): void;
}
