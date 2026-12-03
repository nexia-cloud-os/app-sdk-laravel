<?php

declare(strict_types=1);

namespace Nexia\Approval;

use Nexia\Laravel\Approval\ApprovalQueryFactory;
use Nexia\Laravel\Directory\LegalEntity as DirectoryLegalEntity;
use Nexia\Organization\Contracts\LegalEntity;

final class Approval
{
    public static function query(LegalEntity|DirectoryLegalEntity|string $legalEntity): ApprovalQuery
    {
        return ApprovalQueryFactory::forEntity($legalEntity);
    }
}
