<?php

declare(strict_types=1);

namespace Nexia\Foundation\Contracts;

use Nexia\Foundation\WorkforcePage;

/** A receipt acknowledges durable staging only. Retrying requires the identical page. */
interface WorkforcePublications
{
    public const OPERATION = 'workforce.stage';

    public function stage(WorkforcePage $page): string;
}
