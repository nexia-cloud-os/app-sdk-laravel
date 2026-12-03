<?php

declare(strict_types=1);

namespace Nexia\Contribution\Contracts;

use Nexia\Laravel\Contribution\Contracts\ScopesSubjects;

/** App-owned authorization for the granted subject populations of one organization target. */
interface SubjectScopedResourceQuery extends ResourceAuthorizationContribution, ScopesSubjects {}
