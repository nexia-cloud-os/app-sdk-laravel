<?php

declare(strict_types=1);

use Nexia\AppDescriptors\Contracts\AppDescriptorContribution;
use Nexia\AppDescriptors\AppDescriptorSet;
use Nexia\AppDescriptors\ApprovalDocumentSchema;
use Nexia\AppDescriptors\ApprovalFormBindingDescriptor;
use Nexia\AppDescriptors\PlatformDescriptorWire;

require dirname(__DIR__).'/vendor/autoload.php';

$schema = new ApprovalDocumentSchema(
    appKey: 'sample',
    resourceKey: 'expense_report',
    sections: [[
        'fields' => [
            ['key' => 'title', 'label_key' => 'sample.report.title'],
            [
                'key' => 'lines',
                'type' => 'table',
                'columns' => [[
                    'key' => 'amount',
                    'label_key' => 'sample.report.amount',
                    'type' => 'currency',
                ]],
            ],
        ],
    ]],
);
$binding = new ApprovalFormBindingDescriptor(
    appKey: 'sample',
    resourceKey: 'expense_report',
    actionKey: 'submit',
    labelKey: 'sample.report.submit',
    entryModes: ['create'],
    formWidgetKey: 'sample.expense_report.form',
    documentSchemaKey: $schema->key,
);

$descriptors = new class implements AppDescriptorContribution
{
    public static AppDescriptorSet $descriptors;

    public static function appDescriptors(): AppDescriptorSet
    {
        return self::$descriptors;
    }
};
$descriptors::$descriptors = AppDescriptorSet::of($binding, $schema);

if ($schema->key !== 'sample.expense_report'
    || $binding->key !== 'sample.expense_report.submit'
    || ! $binding->supportsEntryMode('create')
    || $binding->supportsEntryMode('link')
    || $binding->submitPermission() !== $binding->key
    || $descriptors::appDescriptors()->ofType(ApprovalFormBindingDescriptor::class) !== [$binding]
    || $descriptors::appDescriptors()->ofType(ApprovalDocumentSchema::class) !== [$schema]
) {
    throw new RuntimeException('Approval descriptor contracts changed unexpectedly.');
}

try {
    new ApprovalDocumentSchema(
        appKey: 'sample',
        resourceKey: 'invalid',
        sections: [['fields' => [['key' => 'bad', 'type' => 'unsupported']]]],
    );
    throw new RuntimeException('Unsupported Approval document field types must be rejected.');
} catch (InvalidArgumentException) {
    // Expected contract validation.
}

$withDisplay = PlatformDescriptorWire::encode($schema);
$withDisplay['data']['sections'][0]['fields'][1]['columns'][0]['display_key'] = 'amount_label';
assert(PlatformDescriptorWire::encode(PlatformDescriptorWire::decode($withDisplay, 'sample')) === $withDisplay);

foreach (['', ' ', 0, null, ['amount_label']] as $invalidDisplayKey) {
    $invalid = $withDisplay;
    $invalid['data']['sections'][0]['fields'][1]['columns'][0]['display_key'] = $invalidDisplayKey;
    try {
        PlatformDescriptorWire::decode($invalid, 'sample');
        throw new RuntimeException('Invalid approval table display keys must be rejected.');
    } catch (InvalidArgumentException $exception) {
        assert(str_contains($exception->getMessage(), 'display_key'));
    }
}

fwrite(STDOUT, "Approval descriptor contracts are valid.\n");
