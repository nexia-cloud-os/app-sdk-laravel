<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

// Isolate properties absent from older PHP snapshots without inventing business values.
$defaults = [
    \Nexia\Agent\AgentToolDeclaration::class => ['signalTopic' => null],
    \Nexia\AppDescriptors\ApprovalFormBindingDescriptor::class => ['accessEndReservation' => null, 'providesBusinessDate' => false, 'submissionReviewFields' => []],
    \Nexia\AppDescriptors\SignatureDocumentDataSourceDescriptor::class => ['personalDocument' => null],
    \Nexia\Approval\ApprovalCaseSummary::class => ['completedAt' => null],
    \Nexia\Approval\ApprovalSubmissionDelivery::class => ['currentResult' => null],
    \Nexia\Approval\BoundApprovalSubmission::class => ['cancellationSourcePublicId' => null],
    \Nexia\Approval\CurrentBoundApprovalSubmission::class => ['cancellationSourcePublicId' => null],
    \Nexia\Approval\Domain\ApprovalLineStepDefinition::class => ['canAdvance' => false, 'section' => null],
    \Nexia\AsyncWork\AppWorkDefinition::class => ['workConflictGroup' => null],
    \Nexia\AsyncWork\AppWorkSchedule::class => ['tenantManaged' => false],
    \Nexia\Dashboard\DashboardQuerySource::class => ['requiresAllAdditionalReadPermissions' => false],
    \Nexia\Dashboard\DashboardWidget::class => ['height' => null],
    \Nexia\Notification\NotificationPublication::class => ['recipientPermission' => null],
    \Nexia\ResourceImport\ResourceImportPipelineDefinition::class => ['maxRows' => null, 'maxUploadBytes' => null, 'supportsReadOnlyPlan' => false, 'workConflictGroup' => null],
];
foreach ($defaults as $name => $expected) {
    $class = new ReflectionClass($name);
    $old = $class->newInstanceWithoutConstructor();
    $restored = unserialize(serialize($old));
    foreach ($expected as $property => $default) {
        assert($restored->{$property} === $default, $name.'::'.$property);
        $value = match ($property) {
            'maxRows', 'maxUploadBytes' => 123,
            'workConflictGroup', 'recipientPermission', 'cancellationSourcePublicId' => 'sample.work',
            'section' => 'drafting',
            'submissionReviewFields' => ['sample'],
            default => is_bool($default) ? true : $default,
        };
        $class->getProperty($property)->setValue($old, $value);
    }
    $current = unserialize(serialize($old));
    foreach ($expected as $property => $default) {
        assert($current->{$property} === $old->{$property}, $name.'::'.$property);
    }
}
