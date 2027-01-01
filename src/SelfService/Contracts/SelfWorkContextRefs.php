<?php

declare(strict_types=1);

namespace Nexia\SelfService\Contracts;

use Nexia\ResourceReference\Contracts\OpaqueResourceRefs;

/** Resolves an opaque browser work-context reference for its bound actor. */
interface SelfWorkContextRefs extends OpaqueResourceRefs {}
