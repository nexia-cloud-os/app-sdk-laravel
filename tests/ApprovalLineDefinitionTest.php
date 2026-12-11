<?php

declare(strict_types=1);

use Nexia\Approval\Domain\ApprovalException;
use Nexia\Approval\Domain\ApprovalLineDefinition;
use Nexia\Approval\Domain\ApprovalLineStepDefinition;
use Nexia\Approval\Resolver\ResolutionError;
use Nexia\Approval\Resolver\ResolutionErrorCode;
use Nexia\Approval\Resolver\ResolvedApprovalLine;

require dirname(__DIR__).'/vendor/autoload.php';

$line = ApprovalLineDefinition::fromStages([
    [ApprovalLineStepDefinition::approver(10)],
    [ApprovalLineStepDefinition::consultant(20), ApprovalLineStepDefinition::approver(30, true)],
]);

if ($line->toSnapshot() !== [
    [
        'position' => 1,
        'steps' => [[
            'kind' => 'approval',
            'user_id' => 10,
            'is_final_authority' => false,
        ]],
    ],
    [
        'position' => 2,
        'steps' => [
            [
                'kind' => 'consultation',
                'user_id' => 20,
                'is_final_authority' => false,
            ],
            [
                'kind' => 'approval',
                'user_id' => 30,
                'is_final_authority' => true,
            ],
        ],
    ],
]) {
    throw new RuntimeException('Approval line snapshot contract changed unexpectedly.');
}

$invalidCases = [
    static fn (): ApprovalLineDefinition => ApprovalLineDefinition::fromStages([]),
    static fn (): ApprovalLineDefinition => ApprovalLineDefinition::fromStages([[]]),
    static fn (): ApprovalLineDefinition => ApprovalLineDefinition::fromStages([
        [ApprovalLineStepDefinition::approver(10)],
        [ApprovalLineStepDefinition::consultant(10)],
    ]),
    static fn (): ApprovalLineDefinition => ApprovalLineDefinition::fromStages([
        [ApprovalLineStepDefinition::consultant(10)],
    ]),
];

foreach ($invalidCases as $case) {
    try {
        $case();
    } catch (ApprovalException) {
        continue;
    }

    throw new RuntimeException('Invalid approval line was accepted.');
}

try {
    ApprovalLineStepDefinition::consultant(0);
    throw new RuntimeException('Invalid approval actor id was accepted.');
} catch (ApprovalException) {
}

try {
    new ApprovalLineStepDefinition(
        Nexia\Approval\Domain\Enums\ApprovalStepKind::Consultation,
        10,
        true,
    );
    throw new RuntimeException('Consultation step accepted final authority.');
} catch (ApprovalException) {
}

$error = ApprovalException::operationFailed('Diagnostic', 'stable_code', ['field' => 'safe'], 422);

if ($error->getCode() !== 422 || $error->toErrorPayload() !== [
    'code' => 'stable_code',
    'params' => ['field' => 'safe'],
]) {
    throw new RuntimeException('Approval exception payload contract changed unexpectedly.');
}

$resolved = ResolvedApprovalLine::resolved([[ApprovalLineStepDefinition::approver(10)]]);
$failed = ResolvedApprovalLine::failed([
    new ResolutionError(ResolutionErrorCode::ResolverUnavailable, 'Unavailable', reason: 'test.unavailable'),
]);

if (! $resolved->isResolved()
    || $resolved->stages()[0][0]->userId !== 10
    || $failed->isResolved()
    || $failed->firstError()?->category() !== 'availability') {
    throw new RuntimeException('SDK approval resolver result contract changed unexpectedly.');
}

$reviewLine = ApprovalLineDefinition::fromStages([
    [new ApprovalLineStepDefinition(\Nexia\Approval\Domain\Enums\ApprovalStepKind::Approval, 10, false, true, 'drafting')],
    [new ApprovalLineStepDefinition(\Nexia\Approval\Domain\Enums\ApprovalStepKind::Consultation, 20, false, false, 'related')],
]);
assert(\Nexia\Approval\ApprovalWire::line($reviewLine->toSnapshot())->toSnapshot() === $reviewLine->toSnapshot());

$drafting = ['kind' => 'approval', 'user_id' => 1];
$related = ['kind' => 'approval', 'user_id' => 2, 'section' => 'related'];
assert(\Nexia\Approval\ApprovalWire::line([['steps' => [$drafting]], ['steps' => [$related]]]) !== null);
try {
    \Nexia\Approval\ApprovalWire::line([['steps' => [$related]], ['steps' => [$drafting]]]);
    throw new RuntimeException('An unsectioned step must not follow a related stage.');
} catch (ApprovalException $exception) {
    assert($exception->getMessage() === 'Drafting stages must precede related stages.');
}

$sectionedConsultant = ['kind' => 'consultation', 'user_id' => 3, 'section' => 'drafting'];
$implicitConsultant = ['kind' => 'consultation', 'user_id' => 4];
assert(\Nexia\Approval\ApprovalWire::line([['steps' => [$sectionedConsultant, $implicitConsultant]], ['steps' => [$related]]]) !== null);
foreach ([[$sectionedConsultant, $drafting], [$drafting, $sectionedConsultant]] as $mixedStage) {
    try {
        \Nexia\Approval\ApprovalWire::line([['steps' => $mixedStage]]);
        throw new RuntimeException('A sectioned stage must reject mixed approval and consultation, including omitted sections.');
    } catch (ApprovalException $exception) {
        assert($exception->getMessage() === 'A section stage requires one approver or a group of consultants.');
    }
}

try {
    \Nexia\Approval\ApprovalWire::line([['steps' => [$drafting, ['kind' => 'approval', 'user_id' => 5, 'section' => 'drafting']]]]);
    throw new RuntimeException('A sectioned approval stage requires exactly one approver.');
} catch (ApprovalException $exception) {
    assert($exception->getMessage() === 'A section stage requires one approver or a group of consultants.');
}

fwrite(STDOUT, "Approval line contracts passed.\n");
