<?php

declare(strict_types=1);

namespace Nexia\DocumentData\Contracts;

use Nexia\AppDescriptors\Contracts\AppDescriptorContribution;

interface DocumentDataSourceContribution extends AppDescriptorContribution
{
    /** @return list<DocumentDataSourceProvider> */
    public function documentDataSourceProviders(): array;
}
