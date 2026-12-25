<?php

declare(strict_types=1);

namespace Nexia\DocumentData;

/** Explicit consumer purpose; adding a consumer never grants access to a source. */
enum DocumentDataPurpose: string
{
    case SignatureRequestPreparation = 'signature_request_preparation';
    case DocumentPreparation = 'document_preparation';
}

class_alias(DocumentDataPurpose::class, \Nexia\Signature\SignatureDocumentDataPurpose::class);
