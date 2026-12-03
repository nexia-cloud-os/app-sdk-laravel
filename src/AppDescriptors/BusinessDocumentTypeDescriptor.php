<?php

declare(strict_types=1);

namespace Nexia\AppDescriptors;

use InvalidArgumentException;
use Nexia\AppDescriptors\Contracts\AppDescriptor;
use Nexia\ResourceReference\ResourceRef;

/** An installed App's issuance type, backed by its owner-authorized document data provider. */
final readonly class BusinessDocumentTypeDescriptor implements AppDescriptor
{
    public string $key;

    /** @param non-empty-list<string> $fieldKeys */
    public function __construct(
        public string $appKey,
        public string $typeKey,
        public string $name,
        public string $resourceKey,
        public string $permissionKey,
        public string $sourceKey,
        public int $sourceVersion,
        public array $fieldKeys,
        public bool $requiresApproval = false,
        public ?string $presetBody = null,
        public DescriptorStatus $status = DescriptorStatus::Active,
    ) {
        $this->key = $typeKey;
        foreach ([$typeKey, $resourceKey, $permissionKey, $sourceKey] as $key) {
            if (! ResourceRef::hasCanonicalIdentity($appKey, $key)) {
                throw new InvalidArgumentException('A business document type must use keys owned by its App.');
            }
        }
        if (trim($name) === '' || mb_strlen($name) > 160 || $sourceVersion < 1
            || ! array_is_list($fieldKeys) || $fieldKeys === [] || count($fieldKeys) > 25) {
            throw new InvalidArgumentException('Invalid business document type declaration.');
        }
        if ($presetBody !== null && (trim($presetBody) === '' || mb_strlen($presetBody) > 20000)) {
            throw new InvalidArgumentException('The default business document body is empty or too large.');
        }
        foreach ($fieldKeys as $field) {
            if (! is_string($field) || ! SignatureDocumentDataFieldDescriptor::isCanonicalKey($field)) {
                throw new InvalidArgumentException('Business document fields must have canonical keys.');
            }
        }
        if (count(array_unique($fieldKeys)) !== count($fieldKeys)) {
            throw new InvalidArgumentException('A business document field may be declared only once.');
        }
    }

    public function descriptorKey(): string
    {
        return $this->typeKey;
    }
}
