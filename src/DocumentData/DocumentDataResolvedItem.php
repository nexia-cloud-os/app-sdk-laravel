<?php

declare(strict_types=1);

namespace Nexia\DocumentData;

use DateTimeImmutable;
use InvalidArgumentException;
use Nexia\AppDescriptors\DocumentDataFieldDescriptor;
use Nexia\ResourceReference\ResourceRef;

/**
 * Protected typed output from an owner App. Values have no ordinary array or
 * JSON serialization surface; the host must intentionally retrieve them when
 * creating its encrypted preparation snapshot.
 */
final class DocumentDataResolvedItem
{
    /** @var array<string, mixed> */
    private array $values;

    /** @var array<string, mixed> */
    private array $displayValues;

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $displayValues
     */
    public function __construct(
        public readonly ResourceRef $resourceRef,
        public readonly ?string $sourceRevision,
        public readonly ?string $contentHash,
        public readonly ?DateTimeImmutable $effectiveAt,
        array $values,
        array $displayValues = [],
    ) {
        DocumentDataCandidate::assertProvenance($sourceRevision, $contentHash, 'resolved item');

        if (array_is_list($values) || $values === [] || count($values) > DocumentDataLimits::MAX_RESOLVED_ITEM_FIELDS) {
            throw new InvalidArgumentException('Signature document data resolved item values must be a bounded non-empty object.');
        }
        foreach ($values as $key => $value) {
            if (! is_string($key) || ! DocumentDataFieldDescriptor::isCanonicalKey($key)) {
                throw new InvalidArgumentException('Signature document data resolved item value keys must be canonical field keys.');
            }
            DocumentDataLimits::assertBoundedJsonValue($value, "Signature document data resolved item value [{$key}]");
        }
        if (($displayValues !== [] && array_is_list($displayValues)) || count($displayValues) > count($values)) {
            throw new InvalidArgumentException('Signature document data resolved item display values must be a bounded object.');
        }
        foreach ($displayValues as $key => $value) {
            if (! is_string($key) || ! array_key_exists($key, $values)) {
                throw new InvalidArgumentException('Signature document data resolved item display values must correspond to protected values.');
            }
            DocumentDataLimits::assertBoundedJsonValue($value, "Signature document data resolved item display value [{$key}]");
        }
        DocumentDataLimits::assertPayloadByteLength(
            [
                'values' => $values,
                'display_values' => $displayValues,
            ],
            DocumentDataLimits::MAX_SOURCE_RESULT_BYTES,
            'Signature document data resolved item payload',
        );

        $this->values = $values;
        $this->displayValues = $displayValues;
    }

    /** @return array<string, mixed> */
    public function protectedValues(): array
    {
        return $this->values;
    }

    /** @return array<string, mixed> */
    public function displayValues(): array
    {
        return $this->displayValues;
    }

    /** @return array{resource_ref: array<string, mixed>, source_revision: string|null, content_hash: string|null, effective_at: string|null} */
    public function provenance(): array
    {
        return [
            'resource_ref' => $this->resourceRef->toArray(),
            'source_revision' => $this->sourceRevision,
            'content_hash' => $this->contentHash,
            'effective_at' => $this->effectiveAt?->format(DATE_ATOM),
        ];
    }

    // 0.15.1 already knows the public alias, but PHP requires its original private keys.
    private const STORED_PREFIX = "\0".\Nexia\Signature\SignatureDocumentDataResolvedItem::class."\0";

    public function __serialize(): array
    {
        return [
            'resourceRef' => $this->resourceRef,
            'sourceRevision' => $this->sourceRevision,
            'contentHash' => $this->contentHash,
            'effectiveAt' => $this->effectiveAt,
            self::STORED_PREFIX.'values' => $this->values,
            self::STORED_PREFIX.'displayValues' => $this->displayValues,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->__construct(
            $data['resourceRef'],
            $data['sourceRevision'],
            $data['contentHash'],
            $data['effectiveAt'],
            $data[self::STORED_PREFIX.'values'],
            $data[self::STORED_PREFIX.'displayValues'],
        );
    }
}

class_alias(DocumentDataResolvedItem::class, \Nexia\Signature\SignatureDocumentDataResolvedItem::class);
