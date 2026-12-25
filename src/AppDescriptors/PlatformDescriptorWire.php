<?php

declare(strict_types=1);

namespace Nexia\AppDescriptors;

use InvalidArgumentException;
use Nexia\AppDescriptors\Contracts\AppDescriptor;
use Nexia\Approval\Domain\ApprovalRoutePolicyStep;
use Nexia\Approval\Domain\Enums\ApprovalDocumentEditorMode;

/** Data-only platform declarations. Wire input never selects a PHP class. */
final class PlatformDescriptorWire
{
    public const TYPES = [
        'slot_widget' => SlotWidgetDescriptor::class,
        'profile_tab' => ProfileTabDescriptor::class,
        'performance_measurement' => PerformanceMeasurementSourceDescriptor::class,
        'calendar_source' => CalendarSourceDescriptor::class,
        'official_seal_use' => OfficialSealUseDescriptor::class,
        'process_work' => ProcessWorkActionDescriptor::class,
        'process_form' => ProcessUserTaskFormDescriptor::class,
        'signature_bulk' => SignatureBulkBindingDescriptor::class,
        'signature_data' => SignatureDocumentDataSourceDescriptor::class,
        'business_document_type' => BusinessDocumentTypeDescriptor::class,
        'document_data' => DocumentDataSourceDescriptor::class,
        'process_start' => ProcessStartBindingDescriptor::class,
        'process_template' => ProcessTemplateDescriptor::class,
        'decision_template' => DecisionResultTemplateDescriptor::class,
        'approval_binding' => ApprovalFormBindingDescriptor::class,
        'approval_document' => ApprovalDocumentSchema::class,
        'approval_template' => ApprovalBusinessTemplatePresetDescriptor::class,
        'approval_route' => ApprovalRoutePolicyPresetDescriptor::class,
        'signature_template' => SignatureTemplateBindingDescriptor::class,
    ];

    public static function encode(AppDescriptor $descriptor): array
    {
        $type = array_search($descriptor::class, self::TYPES, true);
        if ($type === false) throw new InvalidArgumentException('Unsupported platform descriptor.');
        if ($descriptor instanceof SignatureBulkBindingDescriptor || $descriptor instanceof SignatureTemplateBindingDescriptor || $descriptor instanceof DocumentDataSourceDefinition) {
            return ['type' => $type, 'data' => $descriptor->toArray()];
        }
        $data = $descriptor instanceof ProcessTemplateDescriptor && method_exists($descriptor, 'catalogData')
            ? $descriptor->catalogData() : get_object_vars($descriptor);
        if ($descriptor instanceof ApprovalFormBindingDescriptor && $descriptor->requiredActorPermissionKeys === []) {
            unset($data['requiredActorPermissionKeys']);
        }
        if ($descriptor instanceof ApprovalFormBindingDescriptor && $descriptor->accessEndReservation === null) {
            unset($data['accessEndReservation']);
        }
        if ($descriptor instanceof ApprovalFormBindingDescriptor) {
            if (! $descriptor->providesBusinessDate) unset($data['providesBusinessDate']);
            if ($descriptor->submissionReviewFields === []) unset($data['submissionReviewFields']);
        }
        if ($descriptor instanceof SlotWidgetDescriptor && $descriptor->availabilityResourceKey === null) {
            unset($data['availabilityResourceKey']);
        }
        if ($descriptor instanceof ProfileTabDescriptor) {
            foreach (['widgetKeys', 'legacyTabIds'] as $field) {
                if ($descriptor->$field === []) unset($data[$field]);
            }
        }
        // Keep existing non-copy binding envelopes canonical across SDK upgrades.
        if ($descriptor instanceof ApprovalFormBindingDescriptor && ! $descriptor->supportsDocumentCopy) {
            unset($data['supportsDocumentCopy']);
        }
        if (! $descriptor instanceof ProcessTemplateDescriptor && ! $descriptor instanceof ProcessUserTaskFormDescriptor
            && ! $descriptor instanceof DecisionResultTemplateDescriptor && ! $descriptor instanceof SlotWidgetDescriptor
            && ! $descriptor instanceof ProfileTabDescriptor) unset($data['key']);
        if ($descriptor instanceof DecisionResultTemplateDescriptor) {
            $data['fields'] = array_map(get_object_vars(...), $descriptor->fields);
        }
        if ($descriptor instanceof ProcessWorkActionDescriptor) $data['approvalTask'] = $descriptor->approvalTask === null ? null : get_object_vars($descriptor->approvalTask);
        if ($descriptor instanceof PerformanceMeasurementSourceDescriptor) {
            $data['measurements'] = array_map(static fn ($measurement) => [...get_object_vars($measurement),
                'valueType' => $measurement->valueType->value, 'timeSemantics' => $measurement->timeSemantics->value], $descriptor->measurements);
        }
        $data['status'] = $descriptor->status->value;
        if ($descriptor instanceof ApprovalBusinessTemplatePresetDescriptor) {
            $data['documentEditorMode'] = $descriptor->documentEditorMode->value;
        }
        if ($descriptor instanceof ApprovalRoutePolicyPresetDescriptor) {
            $data['steps'] = array_map(static fn ($step) => $step->toArray(), $descriptor->steps);
        }
        return ['type' => $type, 'data' => $data];
    }

    public static function decode(array $wire, string $appKey): AppDescriptor
    {
        if (array_diff(array_keys($wire), ['type', 'data']) !== [] || ! is_string($wire['type'] ?? null)
            || ! isset(self::TYPES[$wire['type']]) || ! is_array($wire['data'] ?? null)) {
            throw new InvalidArgumentException('Invalid platform descriptor envelope.');
        }
        $data = $wire['data'];
        if ($wire['type'] === 'signature_template') {
            $descriptor = SignatureTemplateBindingDescriptor::fromArray($data);
        } elseif ($wire['type'] === 'signature_bulk') {
            $descriptor = SignatureBulkBindingDescriptor::fromArray($data);
        } elseif ($wire['type'] === 'signature_data') {
            $descriptor = SignatureDocumentDataSourceDescriptor::fromArray($data);
        } elseif ($wire['type'] === 'document_data') {
            $descriptor = DocumentDataSourceDescriptor::fromArray($data);
        } else {
            if ($wire['type'] === 'decision_template') {
                $data['fields'] = array_map(static fn (array $field) => new DecisionResultFieldDescriptor(...$field), $data['fields']);
            }
            if ($wire['type'] === 'process_work' && isset($data['approvalTask'])) $data['approvalTask'] = new ProcessApprovalTaskConfiguration(...$data['approvalTask']);
            if ($wire['type'] === 'performance_measurement') {
                $data['measurements'] = array_map(static function (array $measurement) {
                    $measurement['valueType'] = PerformanceMeasurementValueType::from($measurement['valueType']);
                    $measurement['timeSemantics'] = PerformanceMeasurementTimeSemantics::from($measurement['timeSemantics']);
                    return new PerformanceMeasurementDefinition(...$measurement);
                }, $data['measurements']);
            }
            $data['status'] = DescriptorStatus::from($data['status']);
            if ($wire['type'] === 'approval_template') {
                $data['documentEditorMode'] = ApprovalDocumentEditorMode::from($data['documentEditorMode']);
            }
            if ($wire['type'] === 'approval_route') {
                $data['steps'] = array_map(ApprovalRoutePolicyStep::fromArray(...), $data['steps']);
            }
            $class = self::TYPES[$wire['type']];
            $descriptor = $class === ProcessTemplateDescriptor::class && method_exists($class, 'fromCatalogData')
                ? ProcessTemplateDescriptor::fromCatalogData($data) : new $class(...$data);
        }
        if ((! $descriptor instanceof DecisionResultTemplateDescriptor && ! $descriptor instanceof SlotWidgetDescriptor && ! $descriptor instanceof ProfileTabDescriptor && ! $descriptor instanceof PerformanceMeasurementSourceDescriptor && $descriptor->appKey !== $appKey)
            || ! str_starts_with($descriptor->descriptorKey(), $appKey.'.')
            || ($descriptor instanceof ProfileTabDescriptor && $descriptor->permission !== null && ! str_starts_with($descriptor->permission, $appKey.'.'))
            || self::encode($descriptor) != $wire) {
            throw new InvalidArgumentException('Platform descriptor ownership or canonical shape differs.');
        }
        if ($descriptor instanceof SlotWidgetDescriptor && (
            ! preg_match('/\A[A-Za-z][A-Za-z0-9_.-]{0,190}\z/D', $descriptor->component)
            || ! preg_match('/\A[a-z][a-z0-9_.-]{0,190}\z/D', $descriptor->slot)
            || $descriptor->slotApiVersion < 1 || $descriptor->slotApiVersion > 100
            || ($descriptor->familyKey !== null && ! str_starts_with($descriptor->familyKey, $appKey.'.'))
            || ($descriptor->availabilityResourceKey !== null && ! str_starts_with($descriptor->availabilityResourceKey, $appKey.'.')))) {
            throw new InvalidArgumentException('Invalid slot widget declaration.');
        }
        return $descriptor;
    }
}
