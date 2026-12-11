<?php

declare(strict_types=1);

namespace Nexia\Approval\Domain;

use Nexia\Approval\Domain\Enums\ApprovalStepKind;

final readonly class ApprovalLineDefinition
{
    /**
     * @param  list<list<ApprovalLineStepDefinition>>  $stages
     */
    public function __construct(private array $stages)
    {
        if ($this->stages === []) {
            throw new ApprovalException('Approval line requires at least one stage.');
        }

        $seenUserIds = [];
        $hasApprovalStep = false;
        $relatedStarted = false;

        foreach ($this->stages as $stage) {
            if ($stage === []) {
                throw new ApprovalException('Approval line stage cannot be empty.');
            }

            $sectionedStep = array_find($stage, static fn ($step): bool => $step instanceof ApprovalLineStepDefinition && $step->section !== null);
            foreach ($stage as $step) {
                if (! $step instanceof ApprovalLineStepDefinition) {
                    throw new ApprovalException('Approval line stages must contain step definitions.');
                }

                $section = $step->section ?? 'drafting';
                if ($section === 'drafting' && $relatedStarted) {
                    throw new ApprovalException('Drafting stages must precede related stages.');
                }
                if ($sectionedStep !== null && (
                    $sectionedStep->section !== $section || $sectionedStep->kind !== $step->kind
                    || ($step->kind === ApprovalStepKind::Approval && count($stage) !== 1)
                )) {
                    throw new ApprovalException('A section stage requires one approver or a group of consultants.');
                }
                $relatedStarted = $section === 'related';

                if (in_array($step->userId, $seenUserIds, true)) {
                    throw new ApprovalException('Approval line cannot assign the same user to multiple steps.');
                }

                $hasApprovalStep = $hasApprovalStep || $step->kind === ApprovalStepKind::Approval;
                $seenUserIds[] = $step->userId;
            }
        }

        if (! $hasApprovalStep) {
            throw new ApprovalException('Approval line requires at least one approval step.');
        }
    }

    /**
     * @param  list<list<ApprovalLineStepDefinition>>  $stages
     */
    public static function fromStages(array $stages): self
    {
        return new self($stages);
    }

    /**
     * @return list<list<ApprovalLineStepDefinition>>
     */
    public function stages(): array
    {
        return $this->stages;
    }

    /**
     * @return list<array{position: int, steps: list<array{kind: string, user_id: int, is_final_authority: bool}>}>
     */
    public function toSnapshot(): array
    {
        $snapshot = [];

        foreach ($this->stages as $index => $stage) {
            $snapshot[] = [
                'position' => $index + 1,
                'steps' => array_map(
                    static fn (ApprovalLineStepDefinition $step): array => $step->toArray(),
                    $stage,
                ),
            ];
        }

        return $snapshot;
    }
}
