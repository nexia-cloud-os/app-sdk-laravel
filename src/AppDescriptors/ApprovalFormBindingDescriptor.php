<?php

declare(strict_types=1);

namespace Nexia\AppDescriptors;

use Nexia\AppDescriptors\Contracts\AppDescriptor;

/**
 * App-contributed Approval form domain binding.
 *
 * A binding declares one App-owned business action available through the
 * host-owned Approval composer. It names integration points only: the App
 * remains responsible for validating and persisting its payload, while the
 * host authorizes only contributed, installed, non-removed descriptors.
 */
final class ApprovalFormBindingDescriptor implements AppDescriptor
{
    /** Supported ways a submission can enter the bound resource. */
    public const ENTRY_MODES = ['create', 'link'];

    /** Composite descriptor key `{appKey}.{resourceKey}.{actionKey}`. */
    public readonly string $key;

    /**
     * @param  list<string>  $entryModes
     * @param  list<string>  $additionalSubmitPermissionKeys Alternative capability permissions; the App still authorizes the exact subject.
     */
    public function __construct(
        public readonly string $appKey,
        public readonly string $resourceKey,
        public readonly string $actionKey,
        public readonly string $labelKey,
        public readonly array $entryModes,
        public readonly string $formWidgetKey,
        public readonly string $documentSchemaKey,
        public readonly string $version = '1.0',
        public readonly DescriptorStatus $status = DescriptorStatus::Active,
        public readonly ?string $descriptionKey = null,
        public readonly ?string $approvedLabelKey = null,
        public readonly ?string $rejectedLabelKey = null,
        // Recall and cancellation are outcomes of this binding just as approval
        // and rejection are. Without these, an App can name the first two and
        // the host has to fall back to a subject-less platform label for the
        // other two, so every binding in an App contributes an identically
        // named recalled/cancelled trigger.
        public readonly ?string $recalledLabelKey = null,
        public readonly ?string $cancelledLabelKey = null,
        public readonly ?string $submitPermissionKey = null,
        // Opt in only after both formal and approval-free execution consult the
        // shared requirement at submission. A composer alone is not support.
        public readonly bool $supportsRequirementPolicy = false,
        public readonly array $additionalSubmitPermissionKeys = [],
        // Common-data operations may only be configured company-wide.
        public readonly bool $requirementPolicyLegalEntityScoped = true,
        // Some bindings include mandatory work and configurable conditions; only
        // their contributed contexts are editable, never a blanket bypass.
        public readonly bool $requirementPolicyContextsOnly = false,
        // Opt in only when the create widget can authorize and import a source
        // resource into an independent App draft, never reuse the source handle.
        public readonly bool $supportsDocumentCopy = false,
        /** @var list<string> Additional permissions every deciding actor needs in the submission Legal Entity. */
        public readonly array $requiredActorPermissionKeys = [],
        /** Approved document fields and owning scheduled work for a company access end. */
        public readonly ?array $accessEndReservation = null,
        public readonly bool $providesBusinessDate = false,
        /** @var array<string, string> Scalar request fields safe for the submitter to review, mapped to App translation keys. */
        public readonly array $submissionReviewFields = [],
    ) {
        if (trim($appKey) === '') {
            throw new \InvalidArgumentException('ApprovalFormBindingDescriptor app_key must be a non-empty string.');
        }
        if (trim($resourceKey) === '') {
            throw new \InvalidArgumentException("ApprovalFormBindingDescriptor [{$appKey}] resource_key must be a non-empty string.");
        }
        if (trim($actionKey) === '') {
            throw new \InvalidArgumentException("ApprovalFormBindingDescriptor [{$appKey}.{$resourceKey}] action_key must be a non-empty string.");
        }

        $id = "{$appKey}.{$resourceKey}.{$actionKey}";

        if (trim($labelKey) === '') {
            throw new \InvalidArgumentException("ApprovalFormBindingDescriptor [{$id}] label_key must be a non-empty string.");
        }
        if ($entryModes === []) {
            throw new \InvalidArgumentException("ApprovalFormBindingDescriptor [{$id}] must declare at least one entry mode.");
        }
        foreach ($entryModes as $mode) {
            if (! in_array($mode, self::ENTRY_MODES, true)) {
                throw new \InvalidArgumentException(
                    "ApprovalFormBindingDescriptor [{$id}] entry mode [{$mode}] must be one of: ".implode(', ', self::ENTRY_MODES),
                );
            }
        }
        if (trim($formWidgetKey) === '') {
            throw new \InvalidArgumentException("ApprovalFormBindingDescriptor [{$id}] form_widget_key must be a non-empty string.");
        }
        if (trim($documentSchemaKey) === '') {
            throw new \InvalidArgumentException("ApprovalFormBindingDescriptor [{$id}] document_schema_key must be a non-empty string.");
        }
        if (trim($version) === '') {
            throw new \InvalidArgumentException("ApprovalFormBindingDescriptor [{$id}] version must be a non-empty string.");
        }
        if ($submitPermissionKey !== null && trim($submitPermissionKey) === '') {
            throw new \InvalidArgumentException("ApprovalFormBindingDescriptor [{$id}] submit_permission_key must be a non-empty string or null.");
        }

        foreach ($additionalSubmitPermissionKeys as $permission) {
            if (! is_string($permission) || trim($permission) === '') {
                throw new \InvalidArgumentException("ApprovalFormBindingDescriptor [{$id}] submit permissions must be non-empty strings.");
            }
        }

        foreach ($requiredActorPermissionKeys as $permission) {
            if (! is_string($permission) || trim($permission) === '' || trim($permission) !== $permission) {
                throw new \InvalidArgumentException("ApprovalFormBindingDescriptor [{$id}] actor permissions must be non-empty permission keys.");
            }
        }

        foreach ($submissionReviewFields as $field => $label) {
            if (! is_string($field) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $field)
                || ! is_string($label) || ! str_starts_with($label, $appKey.'.')) {
                throw new \InvalidArgumentException('Review fields require a field name and an app-owned translation key.');
            }
        }
        if ($accessEndReservation !== null) {
            foreach (['party_field', 'effective_date_field', 'work_key'] as $key) {
                if (! is_string($accessEndReservation[$key] ?? null) || $accessEndReservation[$key] === '') {
                    throw new \InvalidArgumentException('Access end reservation requires two document fields and scheduled work.');
                }
            }
            if (count($accessEndReservation) !== 3 || ! str_starts_with($accessEndReservation['work_key'], $appKey.'.')) {
                throw new \InvalidArgumentException('Access end reservation work must belong to the binding owner.');
            }
        }

        $this->key = trim($appKey).'.'.trim($resourceKey).'.'.trim($actionKey);
    }

    public function supportsEntryMode(string $mode): bool
    {
        return in_array($mode, $this->entryModes, true);
    }

    public function submitPermission(): string
    {
        return $this->submitPermissionKey ?? $this->key;
    }

    public function descriptorKey(): string
    {
        return $this->key;
    }

    public function __wakeup(): void
    {
        if (! array_key_exists('accessEndReservation', get_object_vars($this))) {
            $this->accessEndReservation = null;
        }
        $this->providesBusinessDate ??= false;
        $this->submissionReviewFields ??= [];
    }
}
