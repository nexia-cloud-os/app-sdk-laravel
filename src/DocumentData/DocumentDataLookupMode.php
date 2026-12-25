<?php

declare(strict_types=1);

namespace Nexia\DocumentData;

/** App-owned lookup rule named by a signature document data source. */
enum DocumentDataLookupMode: string
{
    case DirectSubject = 'direct_subject';
    case DerivedRef = 'derived_ref';
    case ExplicitSourceRef = 'explicit_source_ref';
    case OwnerScopedQuery = 'owner_scoped_query';
}

class_alias(DocumentDataLookupMode::class, \Nexia\Signature\SignatureDocumentDataLookupMode::class);
