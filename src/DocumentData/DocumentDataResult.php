<?php

declare(strict_types=1);

namespace Nexia\DocumentData;

use InvalidArgumentException;

/**
 * Typed provider outcome. Its protected resolved values stay behind explicit
 * accessors so they cannot accidentally enter a generic catalog or log array.
 */
final class DocumentDataResult
{
    /** @var list<DocumentDataCandidate> */
    private array $candidates;

    /** @var list<DocumentDataResolvedItem> */
    private array $resolvedItems;

    /** @var list<DocumentDataDiagnostic> */
    private array $diagnostics;

    /**
     * @param  list<DocumentDataCandidate>  $candidates
     * @param  list<DocumentDataResolvedItem>  $resolvedItems
     * @param  list<DocumentDataDiagnostic>  $diagnostics
     */
    public function __construct(
        public readonly DocumentDataStatus $status,
        array $candidates = [],
        array $resolvedItems = [],
        array $diagnostics = [],
    ) {
        if (! array_is_list($candidates) || ! array_is_list($resolvedItems) || ! array_is_list($diagnostics)) {
            throw new InvalidArgumentException('Signature document data result collections must be lists.');
        }
        if (count($candidates) > DocumentDataLimits::MAX_LIST_ITEMS
            || count($resolvedItems) > DocumentDataLimits::MAX_LIST_ITEMS
            || count($diagnostics) > 4) {
            throw new InvalidArgumentException('Signature document data result exceeds v1 collection bounds.');
        }

        $candidateRefs = [];
        foreach ($candidates as $candidate) {
            if (! $candidate instanceof DocumentDataCandidate) {
                throw new InvalidArgumentException('Signature document data result candidates must be candidate DTOs.');
            }
            $identity = $candidate->resourceRef->appKey."\0".$candidate->resourceRef->resourceKey."\0".$candidate->resourceRef->resourceId;
            if (isset($candidateRefs[$identity])) {
                throw new InvalidArgumentException('Signature document data result candidates must be unique resource references.');
            }
            $candidateRefs[$identity] = true;
        }

        $resolvedRefs = [];
        foreach ($resolvedItems as $item) {
            if (! $item instanceof DocumentDataResolvedItem) {
                throw new InvalidArgumentException('Signature document data result resolved items must be resolved-item DTOs.');
            }
            $identity = $item->resourceRef->appKey."\0".$item->resourceRef->resourceKey."\0".$item->resourceRef->resourceId;
            if (isset($resolvedRefs[$identity])) {
                throw new InvalidArgumentException('Signature document data result resolved items must be unique resource references.');
            }
            $resolvedRefs[$identity] = true;
        }

        $diagnosticCodes = [];
        foreach ($diagnostics as $diagnostic) {
            if (! $diagnostic instanceof DocumentDataDiagnostic || isset($diagnosticCodes[$diagnostic->code->value])) {
                throw new InvalidArgumentException('Signature document data result diagnostics must be unique bounded diagnostic DTOs.');
            }
            $diagnosticCodes[$diagnostic->code->value] = true;
        }

        match ($status) {
            DocumentDataStatus::Resolved => ($resolvedItems !== [] && $candidates === [])
                ?: throw new InvalidArgumentException('A resolved signature document data result requires resolved items and no candidates.'),
            DocumentDataStatus::SelectionRequired => ($candidates !== [] && $resolvedItems === [])
                ?: throw new InvalidArgumentException('A selection-required signature document data result requires candidates and no resolved items.'),
            DocumentDataStatus::Missing,
            DocumentDataStatus::Stale,
            DocumentDataStatus::Unavailable => ($candidates === [] && $resolvedItems === [])
                ?: throw new InvalidArgumentException('A non-resolved signature document data result must not expose candidates or protected values.'),
        };

        self::assertAggregatePayloadSize($candidates, $resolvedItems, $diagnostics);

        $this->candidates = $candidates;
        $this->resolvedItems = $resolvedItems;
        $this->diagnostics = $diagnostics;
    }

    /** @return list<DocumentDataCandidate> */
    public function candidates(): array
    {
        return $this->candidates;
    }

    /** @return list<DocumentDataResolvedItem> */
    public function resolvedItems(): array
    {
        return $this->resolvedItems;
    }

    /** @return list<DocumentDataDiagnostic> */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }

    /**
     * This private envelope exists only for bound checking. It is not a
     * serialization API: callers still retrieve protected values explicitly
     * from a resolved item when creating an encrypted host snapshot.
     *
     * @param  list<DocumentDataCandidate>  $candidates
     * @param  list<DocumentDataResolvedItem>  $resolvedItems
     * @param  list<DocumentDataDiagnostic>  $diagnostics
     */
    private static function assertAggregatePayloadSize(array $candidates, array $resolvedItems, array $diagnostics): void
    {
        DocumentDataLimits::assertPayloadByteLength(
            [
                'candidates' => array_map(
                    static fn (DocumentDataCandidate $candidate): array => $candidate->toArray(),
                    $candidates,
                ),
                'resolved_items' => array_map(
                    static fn (DocumentDataResolvedItem $item): array => [
                        'provenance' => $item->provenance(),
                        'values' => $item->protectedValues(),
                        'display_values' => $item->displayValues(),
                    ],
                    $resolvedItems,
                ),
                'diagnostics' => array_map(
                    static fn (DocumentDataDiagnostic $diagnostic): array => $diagnostic->toArray(),
                    $diagnostics,
                ),
            ],
            DocumentDataLimits::MAX_SOURCE_RESULT_BYTES,
            'Signature document data result',
        );
    }

    // 0.15.1 already knows the public alias, but PHP requires its original private keys.
    private const STORED_PREFIX = "\0".\Nexia\Signature\SignatureDocumentDataResult::class."\0";

    public function __serialize(): array
    {
        return [
            'status' => $this->status,
            self::STORED_PREFIX.'candidates' => $this->candidates,
            self::STORED_PREFIX.'resolvedItems' => $this->resolvedItems,
            self::STORED_PREFIX.'diagnostics' => $this->diagnostics,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->__construct(
            $data['status'],
            $data[self::STORED_PREFIX.'candidates'],
            $data[self::STORED_PREFIX.'resolvedItems'],
            $data[self::STORED_PREFIX.'diagnostics'],
        );
    }
}

class_alias(DocumentDataResult::class, \Nexia\Signature\SignatureDocumentDataResult::class);
