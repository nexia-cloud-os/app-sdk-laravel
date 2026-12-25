<?php

declare(strict_types=1);

namespace Nexia\DocumentData;

/** Cardinality declared by an App-owned signature document data source. */
enum DocumentDataCardinality: string
{
    case One = 'one';
    case Many = 'many';
}

class_alias(DocumentDataCardinality::class, \Nexia\Signature\SignatureDocumentDataCardinality::class);
