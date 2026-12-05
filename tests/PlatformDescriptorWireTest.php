<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Nexia\AppDescriptors\PlatformDescriptorWire;
use Nexia\AppDescriptors\BusinessDocumentTypeDescriptor;
use Nexia\AppDescriptors\ProcessStartBindingDescriptor;
use Nexia\AppDescriptors\ApprovalDocumentSchema;
use Nexia\AppDescriptors\ApprovalRoutePolicyPresetDescriptor;
use Nexia\Approval\Domain\ApprovalRoutePolicyStep;

$binding = new \Nexia\AppDescriptors\ApprovalFormBindingDescriptor('sample', 'record', 'submit', 'sample.submit', ['create'], 'sample.submit', 'sample.record');
$encodedBinding = PlatformDescriptorWire::encode($binding);
assert(! array_key_exists('agentSubmissionActionKey', $encodedBinding['data']));
$invalidBinding = $encodedBinding;
$invalidBinding['data']['agentSubmissionActionKey'] = 'sample.record.submit';
$rejected = false;
try { PlatformDescriptorWire::decode($invalidBinding, 'sample'); } catch (Error $error) { $rejected = str_contains($error->getMessage(), 'Unknown named parameter $agentSubmissionActionKey'); }
assert($rejected);

foreach ([
    new \Nexia\AppDescriptors\CalendarSourceDescriptor('sample', 'sample.record', 'my-records', 'sample.record.label', 'sample.record.read'),
    new BusinessDocumentTypeDescriptor(
        appKey: 'sample', typeKey: 'sample.confirmation', name: 'Confirmation',
        resourceKey: 'sample.record', permissionKey: 'sample.record.issue',
        sourceKey: 'sample.record_fields', sourceVersion: 1, fieldKeys: ['reference'],
        requiresApproval: true, presetBody: 'Reference {{reference}}',
    ),
    new \Nexia\AppDescriptors\ApprovalFormBindingDescriptor('sample', 'record', 'submit', 'sample.submit', ['create'], 'sample.submit', 'sample.record', requiredActorPermissionKeys: ['sample.record.authorize']),
    new \Nexia\AppDescriptors\SignatureBulkBindingDescriptor('sample', 'sample.contract', '1.0', 1,
        ['sample.record'], [new \Nexia\AppDescriptors\SignatureBulkRoleAssignmentPolicy('signer', [\Nexia\Signature\SignatureBulkParticipantAssignmentSource::BindingResolved])],
        [\Nexia\Signature\SignatureInvitationChannel::Email], [\Nexia\Signature\SignatureAuthenticationMethod::EmailOtp],
        'sample.record', 'sample.record.label', true),
    new \Nexia\AppDescriptors\ApprovalFormBindingDescriptor('sample', 'record', 'submit', 'sample.submit', ['create'], 'sample.submit', 'sample.record'),
    new \Nexia\AppDescriptors\ApprovalFormBindingDescriptor('sample', 'record', 'submit', 'sample.submit', ['create'], 'sample.submit', 'sample.record', supportsDocumentCopy: true),
    new \Nexia\AppDescriptors\PerformanceMeasurementSourceDescriptor('sample.record', '1', [
        new \Nexia\AppDescriptors\PerformanceMeasurementDefinition('count', '1', 'sample.count', 'count',
            \Nexia\AppDescriptors\PerformanceMeasurementValueType::Integer, \Nexia\AppDescriptors\PerformanceMeasurementTimeSemantics::Period),
    ]),
    new \Nexia\AppDescriptors\SlotWidgetDescriptor('sample.record.submit', '1.0', 'approval.composer.business_form', 'sample.record.submit', 1),
    new \Nexia\AppDescriptors\SlotWidgetDescriptor('sample.self.profile', '1.0', 'profile.self.overview', 'SampleProfile', 2, permission: 'sample.profile.read', familyKey: 'sample.self'),
    new \Nexia\AppDescriptors\ProfileTabDescriptor('sample.attendance', 'sample.attendance.title', 'SampleAttendanceTab', 'sample.attendance.read'),
    new \Nexia\AppDescriptors\DecisionResultTemplateDescriptor('sample.decision', '1.0', 'sample.decision.label',
        [new \Nexia\AppDescriptors\DecisionResultFieldDescriptor('approved', 'sample.approved', 'boolean', 'plain')]),
    new \Nexia\AppDescriptors\OfficialSealUseDescriptor('sample', 'sample.document.issued', ['sample.document.issue']),
    new ProcessStartBindingDescriptor('sample', 'start', 'sample.process', 'process', 'sample.record', 'sample.record.start', 'sample.start'),
    new \Nexia\AppDescriptors\ProcessWorkActionDescriptor('serviceTask', 'sample', 'finish', 'sample.finish', 'sample.finish'),
    new \Nexia\AppDescriptors\ProcessUserTaskFormDescriptor('sample.form', 'sample', 'sample.form.title',
        rendering: ['mode' => 'slot_widget', 'slot' => \Nexia\AppDescriptors\ProcessUserTaskFormDescriptor::FORM_SLOT, 'component' => 'SampleForm', 'slot_api_version' => 1], submissionActionKey: 'submit'),
    new \Nexia\AppDescriptors\SignatureDocumentDataSourceDescriptor(
        'sample', 'sample.document', 1, ['sample.record'], \Nexia\Signature\SignatureDocumentDataCardinality::One,
        \Nexia\Signature\SignatureDocumentDataLookupMode::DerivedRef, [],
        [new \Nexia\AppDescriptors\SignatureDocumentDataFieldDescriptor('name', \Nexia\Signature\SignatureDocumentDataFieldType::String,
            true, \Nexia\Signature\SignatureDataClassification::Confidential, [\Nexia\Signature\SignatureDocumentDataFormatter::Plain], 'sample.name')],
        ['name' => 'Synthetic'], 'sample.document.title', 'sample.document.description', defaultSourceRefAnchor: 'record',
    ),
    new ApprovalDocumentSchema('sample', 'record', [['fields' => [['key' => 'name', 'label_key' => 'sample.name']]]]),
    new ApprovalRoutePolicyPresetDescriptor('sample', 'route', 'sample.route', [new ApprovalRoutePolicyStep('fixed_users', ['users' => [1]])]),
] as $descriptor) {
    $wire = json_decode(json_encode(PlatformDescriptorWire::encode($descriptor), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    assert(PlatformDescriptorWire::encode(PlatformDescriptorWire::decode($wire, 'sample')) === $wire);
    foreach ([['wire' => $wire, 'app' => 'foreign'], ['wire' => [...$wire, 'type' => 'Some\\Class'], 'app' => 'sample'],
        ['wire' => [...$wire, 'extra' => true], 'app' => 'sample'], ['wire' => [...$wire, 'data' => [...$wire['data'], 'unexpected' => true]], 'app' => 'sample']] as $bad) {
        $rejected = false;
        try { PlatformDescriptorWire::decode($bad['wire'], $bad['app']); } catch (Throwable) { $rejected = true; }
        assert($rejected);
    }
}
echo "Platform descriptor boundary passed.\n";

foreach ([
    ['foreign.attendance', 'sample.attendance.read'],
    ['sample.attendance', 'foreign.attendance.read'],
] as [$key, $permission]) {
    $wire = PlatformDescriptorWire::encode(new \Nexia\AppDescriptors\ProfileTabDescriptor($key, 'sample.title', 'SampleAttendanceTab', $permission));
    $rejected = false;
    try { PlatformDescriptorWire::decode($wire, 'sample'); } catch (InvalidArgumentException) { $rejected = true; }
    assert($rejected);
}

// The catalog uses the same document locator as the PHP descriptor.
$storedProcessStart = [
    'type' => 'process_start',
    'data' => [
        'appKey' => 'sample',
        'bindingKey' => 'start',
        'documentKey' => 'sample.process',
        'processId' => 'process',
        'resourceKey' => 'sample.record',
        'startPermissionKey' => 'sample.record.start',
        'labelKey' => 'sample.start',
        'version' => '1.0',
        'status' => 'active',
    ],
];
$decodedStart = PlatformDescriptorWire::decode($storedProcessStart, 'sample');
assert($decodedStart instanceof ProcessStartBindingDescriptor);
assert($decodedStart->documentKey === 'sample.process');
assert(json_encode(PlatformDescriptorWire::encode($decodedStart)) === json_encode($storedProcessStart));

$ambiguousStart = $storedProcessStart;
$ambiguousStart['data']['definitionKey'] = 'sample.different';
$rejected = false;
try { PlatformDescriptorWire::decode($ambiguousStart, 'sample'); } catch (Throwable) { $rejected = true; }
assert($rejected);

foreach ([['foreign.issue'], [], ['sample.issue', 'sample.issue'], ['sample.issue*'], [null]] as $permissions) {
    $rejected = false;
    try { new \Nexia\AppDescriptors\OfficialSealUseDescriptor('sample', 'sample.document.issued', $permissions); }
    catch (InvalidArgumentException) { $rejected = true; }
    assert($rejected);
}

$hyphenated = new \Nexia\AppDescriptors\SlotWidgetDescriptor('sample-app.record.submit', '1.0', 'approval.composer.business_form', 'sample-app.record.submit', 2);
$wire = PlatformDescriptorWire::encode($hyphenated);
assert(PlatformDescriptorWire::decode($wire, 'sample-app')->component === 'sample-app.record.submit');
foreach (['../record', 'Some\\Class', 'https://example.invalid/component', '<script>'] as $component) {
    $invalid = $wire;
    $invalid['data']['component'] = $component;
    $rejected = false;
    try { PlatformDescriptorWire::decode($invalid, 'sample-app'); } catch (InvalidArgumentException) { $rejected = true; }
    assert($rejected);
}


// An omitted availability field preserves legacy catalog fingerprints.
$legacyWidget = new \Nexia\AppDescriptors\SlotWidgetDescriptor('sample.profile', '1.0', 'profile.self.overview', 'SampleProfile', 2);
$legacyWire = PlatformDescriptorWire::encode($legacyWidget);
assert(! array_key_exists('availabilityResourceKey', $legacyWire['data']));
assert(PlatformDescriptorWire::encode(PlatformDescriptorWire::decode($legacyWire, 'sample')) === $legacyWire);
$conditional = new \Nexia\AppDescriptors\SlotWidgetDescriptor('sample.team', '1.0', 'profile.team.overview', 'SampleTeam', 2,
    permission: 'sample.grant.read', familyKey: 'sample.team', availabilityResourceKey: 'sample.team_availability');
$conditionalWire = PlatformDescriptorWire::encode($conditional);
assert(PlatformDescriptorWire::decode($conditionalWire, 'sample')->availabilityResourceKey === 'sample.team_availability');
$conditionalWire['data']['availabilityResourceKey'] = 'foreign.availability';
$rejected = false;
try { PlatformDescriptorWire::decode($conditionalWire, 'sample'); } catch (InvalidArgumentException) { $rejected = true; }
assert($rejected);


// Optional additions keep old direct-component envelopes byte-for-byte canonical.
$tab = new \Nexia\AppDescriptors\ProfileTabDescriptor('sample.records', 'sample.records', 'Records', 'sample.read');
$wire = PlatformDescriptorWire::encode($tab);
assert(! array_key_exists('widgetKeys', $wire['data']));
assert(! array_key_exists('legacyTabIds', $wire['data']));
assert($wire === ['type' => 'profile_tab', 'data' => [
    'key' => 'sample.records', 'labelKey' => 'sample.records',
    'component' => 'Records', 'permission' => 'sample.read',
    'sort' => 100, 'status' => 'active',
]]);
assert(PlatformDescriptorWire::encode(PlatformDescriptorWire::decode($wire, 'sample')) === $wire);

$group = new \Nexia\AppDescriptors\ProfileTabDescriptor(
    key: 'sample.records', labelKey: 'sample.records',
    widgetKeys: ['sample.profile.records'], legacyTabIds: ['records'],
);
$wire = PlatformDescriptorWire::encode($group);
assert(PlatformDescriptorWire::encode(PlatformDescriptorWire::decode($wire, 'sample')) === $wire);
foreach ([
    ['widgetKeys' => ['foreign.records']],
    ['widgetKeys' => ['sample.records', 'sample.records']],
    ['widgetKeys' => ['sample.records'], 'legacyTabIds' => ['overview']],
    ['widgetKeys' => ['sample.records'], 'legacyTabIds' => ['../settings']],
    ['widgetKeys' => ['sample.records'], 'component' => 'Records', 'permission' => 'sample.read'],
    [],
] as $arguments) {
    $rejected = false;
    try { new \Nexia\AppDescriptors\ProfileTabDescriptor(...['key' => 'sample.records', 'labelKey' => 'sample.records', ...$arguments]); }
    catch (InvalidArgumentException) { $rejected = true; }
    assert($rejected);
}
$target = new \Nexia\SelfService\SelfServiceReturnTarget('sample.records');
assert($target->tab === 'sample.records');
