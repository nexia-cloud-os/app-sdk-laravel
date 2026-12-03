<?php

declare(strict_types=1);

namespace Nexia\Laravel\Identity;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use Nexia\Identity\Contracts\ActorDirectory;
use Nexia\Identity\Contracts\PartyBusinessDirectory;
use Nexia\Identity\Contracts\PartyRelationshipDirectory;
use Nexia\Identity\Contracts\PersonProfileDirectory;
use Nexia\Laravel\Identity\Contracts\PartyDirectory;

/** @internal Laravel binding resolution for the public identity query API. */
abstract readonly class IdentityDirectoryResolver
{
    public function __construct(
        private Container $container,
    ) {
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('Unexpected identity query arguments.');
        }
    }

    /** @internal Resolve only the contract needed by the selected operation. */
    public function resolveDirectory(string $target): object|null
    {
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('Unexpected identity query arguments.');
        }
        $contract = $this->contractFor($target);
        if ($contract === null || ! $this->container->bound($contract)) {
            return null;
        }
        $directory = $this->container->make($contract);
        if (! $directory instanceof $contract) {
            throw new \RuntimeException('Invalid identity directory binding.');
        }

        return $directory;
    }

    /** @internal A transient binding may restore a different authority for each read. */
    public function sharesDirectory(string $target): bool
    {
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('Unexpected identity query arguments.');
        }
        $contract = $this->contractFor($target);
        return $contract !== null && $this->container instanceof \Illuminate\Container\Container
            && $this->container->isShared($contract);
    }

    private function contractFor(string $target): ?string
    {
        return match ($target) {
            'party' => PartyDirectory::class,
            'user' => ActorDirectory::class,
            'profile' => PersonProfileDirectory::class,
            'business' => PartyBusinessDirectory::class,
            'relationship' => PartyRelationshipDirectory::class,
            default => null,
        };
    }
}
