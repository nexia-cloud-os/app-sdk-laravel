<?php

declare(strict_types=1);

namespace Nexia\DocumentData;

/** The closed v1 value vocabulary for signature document data fields. */
enum DocumentDataFieldType: string
{
    case String = 'string';
    case Text = 'text';
    case Date = 'date';
    case DateTime = 'datetime';
    case Boolean = 'boolean';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Money = 'money';
    case ResourceRef = 'resource_ref';
    case Object = 'object';
    case List = 'list';
}

class_alias(DocumentDataFieldType::class, \Nexia\Signature\SignatureDocumentDataFieldType::class);
