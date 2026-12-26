<?php

declare(strict_types=1);

namespace Nexia\Testing;

use Nexia\ResourceReference\Contracts\ResourceReferenceQueries;

abstract class ReferenceQueryFixture implements ResourceReferenceQueries
{
    use ReadsReferenceSelectors;

    abstract public function record(...$args);
    abstract public function records(...$args);
    abstract public function completeRange(...$args);
    abstract public function rangePage(...$args);
    abstract public function rangeMatches(...$args);
    abstract public function matchPage(...$args);
    abstract public function matches(...$args);
}
