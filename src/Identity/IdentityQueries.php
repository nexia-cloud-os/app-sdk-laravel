<?php

declare(strict_types=1);

namespace Nexia\Identity;

use InvalidArgumentException;
use Nexia\Laravel\Identity\IdentityDirectoryResolver;
use Nexia\Identity\Contracts\Actor;
use Nexia\Identity\Query\IdentityQuery;
use Nexia\Identity\Query\IdentityQueryBatch;
use Nexia\Identity\Query\IdentityBusinessQuery;
use Nexia\Identity\Query\IdentityRead;

/**
 * Standard identity reads without changing the existing host contracts.
 *
 * @deprecated Use Nexia\Laravel\Directory\Party and User for directory reads,
 *             or PersonProfileDirectory for profile reads. Existing batches remain supported.
 */
final readonly class IdentityQueries extends IdentityDirectoryResolver
{
    public function query(string $target, ?Actor $actor = null): IdentityQuery|IdentityBusinessQuery
    {
        if (func_num_args() > 2) {
            throw new InvalidArgumentException('Unexpected identity query arguments.');
        }
        if ($actor !== null && $target !== 'party_business') {
            return new IdentityQuery('unsupported', null);
        }
        return match ($target) {
            'party', 'user', 'profile' => new IdentityQuery($target, $this),
            'party_business' => new IdentityBusinessQuery($actor, $this, $this),
            default => new IdentityQuery($target, null),
        };
    }

    /** @param list<IdentityRead> $queries */
    public function queryBatch(array $queries): IdentityQueryBatch
    {
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('Unexpected identity query arguments.');
        }
        return new IdentityQueryBatch($queries);
    }
}
