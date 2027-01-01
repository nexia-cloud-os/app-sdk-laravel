<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory\Internal;

use Closure;
use Nexia\Laravel\Approval\ApprovalQueryFactory;
use Nexia\Laravel\Directory\{LegalEntity, OperatingUnit, Party, Site, User};
use Nexia\Laravel\Models\NexiaModel;
use Nexia\Laravel\ResourceComposition\OrganizationReferenceProjection;

/** @internal Host boot only. Factories must resolve the current request, never retain its actor. */
final readonly class DirectoryHost
{
    public function __construct(
        public Closure $actors,
        public Closure $organizations,
        public Closure $parties,
        public Closure $relationships,
        public Closure $profiles,
        public Closure $sites,
        public ?Closure $evidence = null,
        public ?Closure $projection = null,
        public ?Closure $save = null,
    ) {}

    public function install(): void
    {
        foreach ([User::class, Party::class, LegalEntity::class, OperatingUnit::class, Site::class,
            NexiaModel::class, OrganizationReferenceProjection::class, ApprovalQueryFactory::class] as $consumer) {
            $consumer::installDirectoryHost($this);
        }
    }
}
