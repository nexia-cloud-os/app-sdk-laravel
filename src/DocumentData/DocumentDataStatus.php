<?php

declare(strict_types=1);

namespace Nexia\DocumentData;

/** Non-probing public resolution statuses for signature document data. */
enum DocumentDataStatus: string
{
    case Resolved = 'resolved';
    case SelectionRequired = 'selection_required';
    case Missing = 'missing';
    case Stale = 'stale';
    case Unavailable = 'unavailable';
}

class_alias(DocumentDataStatus::class, \Nexia\Signature\SignatureDocumentDataStatus::class);
