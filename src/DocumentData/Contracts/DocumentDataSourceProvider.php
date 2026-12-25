<?php

declare(strict_types=1);

namespace Nexia\DocumentData\Contracts;

use Nexia\DocumentData\DocumentDataQuery;
use Nexia\DocumentData\DocumentDataResult;

/**
 * App-owned protected data lookup. The same method handles initial candidate
 * lookup and exact selected-resource revalidation through the query's
 * selectedResourceRefs, so Core never reconstructs owner selection rules.
 */
interface DocumentDataSourceProvider
{
    public function appKey(): string;

    public function sourceKey(): string;

    public function sourceVersion(): int;

    public function resolve(DocumentDataQuery $query): DocumentDataResult;
}

class_alias(DocumentDataSourceProvider::class, \Nexia\Signature\Contracts\SignatureDocumentDataSourceProvider::class);
