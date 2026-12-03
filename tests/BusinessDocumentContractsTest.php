<?php

declare(strict_types=1);

use Nexia\AppDescriptors\BusinessDocumentTypeDescriptor;
use Nexia\BusinessDocument\Contracts\BusinessDocumentHost;
use Nexia\Identity\Contracts\Actor;
use Nexia\ResourceReference\ResourceRef;

require dirname(__DIR__).'/vendor/autoload.php';

$type = [
    'appKey' => 'sample', 'typeKey' => 'sample.confirmation', 'name' => 'Confirmation',
    'resourceKey' => 'sample.record', 'permissionKey' => 'sample.record.issue',
    'sourceKey' => 'sample.record_fields', 'sourceVersion' => 1, 'fieldKeys' => ['number'],
];
assert((new BusinessDocumentTypeDescriptor(...$type))->descriptorKey() === 'sample.confirmation');
foreach ([
    ['typeKey' => 'other.confirmation'], ['resourceKey' => 'other.record'],
    ['permissionKey' => 'other.record.issue'], ['sourceKey' => 'other.record_fields'],
    ['name' => ' '], ['sourceVersion' => 0], ['fieldKeys' => []],
    ['fieldKeys' => ['number', 'number']], ['fieldKeys' => ['Invalid field']],
    ['fieldKeys' => ['nested' => 'number']], ['fieldKeys' => range(1, 26)],
    ['presetBody' => ' '], ['presetBody' => str_repeat('x', 20001)],
] as $invalid) {
    try {
        new BusinessDocumentTypeDescriptor(...array_replace($type, $invalid));
        throw new RuntimeException('An invalid document declaration was accepted: '.key($invalid));
    } catch (InvalidArgumentException) {
    }
}

$request = new ReflectionMethod(BusinessDocumentHost::class, 'request');
$params = $request->getParameters();
assert($request->getNumberOfRequiredParameters() === 5);
assert(array_map(fn ($param) => $param->getName(), $params) === [
    'actor', 'typeKey', 'legalEntityId', 'source', 'idempotencyKey', 'templateId', 'purpose', 'recipient', 'purposeDetail',
]);
assert((string) $params[0]->getType() === Actor::class);
assert((string) $params[3]->getType() === ResourceRef::class);
foreach (array_slice($params, 5) as $optional) {
    assert($optional->getDefaultValue() === null);
}
$status = new ReflectionMethod(BusinessDocumentHost::class, 'status');
assert($status->getNumberOfRequiredParameters() === 2);
assert((string) $status->getParameters()[0]->getType() === Actor::class);
assert((string) $request->getReturnType() === 'array' && (string) $status->getReturnType() === 'array');

echo "Business document declarations and issuance host contract passed.\n";
