<?php

declare(strict_types=1);

use Nexia\AsyncWork\BackgroundOperationReservation;
use Nexia\AsyncWork\Contracts\BackgroundOperationStore;
use Nexia\ResourceImport\Analysis\Contracts\ImportAnalysisStore;
use Nexia\ResourceImport\Analysis\ImportAnalysisResult;
use Nexia\ResourceImport\Analysis\ImportAnalysisSnapshot;
use Nexia\ResourceImport\Analysis\ImportRowSpool;
use Nexia\ResourceImport\Contracts\ImportRecipeProvider;
use Nexia\ResourceImport\Contracts\ImportFileCapabilityContribution;
use Nexia\ResourceImport\Contracts\ResourceImportPipeline;
use Nexia\ResourceImport\DataMigrationStageIdentity;
use Nexia\ResourceImport\Decision\ChoiceOption;
use Nexia\ResourceImport\Decision\MultipleChoiceDecision;
use Nexia\ResourceImport\Execution\Contracts\QueuedImportExecution;
use Nexia\ResourceImport\FillRuleProposal;
use Nexia\ResourceImport\ImportContributionValidator;
use Nexia\ResourceImport\ImportRowDisposition;
use Nexia\ResourceImport\ImportFileCapability;
use Nexia\ResourceImport\ImportRecipeDefinition;
use Nexia\ResourceImport\ImportSourceProfile;
use Nexia\ResourceImport\Plan\ImportPlan;
use Nexia\ResourceImport\ResourceImportPipelineDefinition;
use Nexia\ResourceImport\Workbook\Contracts\SafeWorkbookInspector;
use Nexia\ResourceTransfer\TransferSchema;

require __DIR__.'/register-source-autoload.php';

abstract class ResourceImportContractsRecipe implements ImportRecipeProvider {}

abstract class ResourceImportContractsPipeline implements ResourceImportPipeline {}

$customImportCapability = new class implements ImportFileCapabilityContribution
{
    public static function importFileCapabilities(): array
    {
        return [new ImportFileCapability(
            resourceKey: 'fixture.custom-register',
            permissionKeys: ['fixture.custom-register.import'],
            formats: ['csv'],
        )];
    }
};
assert($customImportCapability::importFileCapabilities()[0]->toArray() === [
    'resource_key' => 'fixture.custom-register',
    'permission_keys' => ['fixture.custom-register.import'],
    'formats' => ['csv'],
]);

function validRecipeDefinition(): ImportRecipeDefinition
{
    return new ImportRecipeDefinition(
        resourceKey: 'fixture.library_loans',
        schema: TransferSchema::make()
            ->key('loan_number', required: true)
            ->field('member_name', required: true),
        recipeClass: ResourceImportContractsRecipe::class,
        columnAliases: [
            'loan_number' => ['대출번호', 'Loan No'],
            'member_name' => ['회원명', 'Member Name'],
        ],
        permissionKeys: ['fixture.library_loan.import'],
        requestsCoreResources: ['directory.party'],
    );
}

function validPipelineDefinition(): ResourceImportPipelineDefinition
{
    return new ResourceImportPipelineDefinition(
        resourceKey: 'fixture.loan_transaction',
        schema: TransferSchema::make()
            ->key('transaction_key', required: true)
            ->field('amount', type: 'decimal', required: true)
            ->field('currency', required: true),
        handlerClass: ResourceImportContractsPipeline::class,
        permissionKeys: ['fixture.loan_transaction.import'],
        fillRuleProposals: [new FillRuleProposal(
            key: 'currency',
            value: 'KRW',
            basisKey: 'fixture.loan_transaction.fill.currency.basis',
        )],
        columnAliases: ['transaction_key' => ['거래번호']],
        sourceProfiles: [new ImportSourceProfile(
            key: 'ecount',
            labelKey: 'fixture.import.sources.ecount',
            columnAliases: ['transaction_key' => ['거래번호']],
        )],
        templateExampleRows: [['transaction_key' => 'TX-001', 'amount' => 1200, 'currency' => 'KRW']],
        dataMigrationStage: new DataMigrationStageIdentity(
            stageKey: 'fixture.loan_transactions',
            providerKey: 'ecount',
            targetKey: 'fixture',
        ),
    );
}

function importContractMustFail(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        if (! str_contains($exception->getMessage(), $message)) {
            throw new RuntimeException(
                "Expected failure containing [{$message}], got [{$exception->getMessage()}].",
            );
        }

        return;
    }

    throw new RuntimeException("Expected import contract failure containing [{$message}].");
}

ImportContributionValidator::portfolio(
    [validRecipeDefinition()],
    [validPipelineDefinition()],
);
assert(validPipelineDefinition()->templateExampleRows[0]['transaction_key'] === 'TX-001');

importContractMustFail(
    fn () => ImportContributionValidator::pipeline(new ResourceImportPipelineDefinition(
        resourceKey: 'fixture.bad_template_example',
        schema: TransferSchema::make()->field('name'),
        handlerClass: ResourceImportContractsPipeline::class,
        templateExampleRows: [['unknown' => 'value']],
    )),
    'invalid template example value',
);

$spool = ImportRowSpool::create();
$spool->append(['line' => 2, 'values' => ['사번', 0, 1.5]]);
$spool->append(['line' => 3, 'values' => ['E001', null, true]]);
assert(count($spool) === 2);
$firstPass = iterator_to_array($spool, false);
$secondPass = iterator_to_array($spool, false);
assert($firstPass === $secondPass);
assert($firstPass[0]['values'][0] === '사번');
try {
    $spool->append(['line' => 4]);
    throw new RuntimeException('A sealed import row spool accepted another row.');
} catch (RuntimeException $exception) {
    assert($exception->getMessage() === 'Cannot append to a sealed import row spool.');
}

$damaged = ImportRowSpool::create();
$damaged->append(['line' => 1, 'text' => str_repeat('가', 30000)]);
$damaged->append(['line' => 2]);
$damaged->seal();
$path = (new ReflectionProperty($damaged, 'path'))->getValue($damaged);
$lines = file($path);
assert(count($lines) === 2);
foreach ([$lines[0], $lines[0]."null\n", $lines[0].trim($lines[1]), implode('', $lines).$lines[1]] as $invalid) {
    file_put_contents($path, $invalid);
    try {
        foreach ($damaged as $_) {
            throw new LogicException('A resized spool exposed a partial snapshot.');
        }
        throw new LogicException('A damaged import row spool was accepted.');
    } catch (RuntimeException $error) {
        assert(str_contains($error->getMessage(), 'import row spool'));
    }
}
// Equal-size damage bypasses the length check but must not pass a full read.
file_put_contents($path, $lines[0].trim($lines[1]).' ');
try {
    iterator_to_array($damaged);
    throw new LogicException('A missing record terminator was accepted.');
} catch (RuntimeException $error) {
    assert($error->getMessage() === 'Invalid import row spool record.');
}
unset($damaged);

$failed = ImportRowSpool::create();
$writer = new ReflectionProperty($failed, 'writer');
fclose($writer->getValue($failed));
$writer->setValue($failed, fopen(__FILE__, 'rb'));
set_error_handler(static fn () => throw new ErrorException('Simulated spool write failure.'));
try {
    $failed->append(['large' => str_repeat('x', 65536)]);
    throw new LogicException('An unwritable spool accepted a batch.');
} catch (ErrorException $error) {
    assert($error->getMessage() === 'Simulated spool write failure.');
} finally {
    restore_error_handler();
}
try {
    $failed->seal();
    throw new LogicException('A failed write was retried.');
} catch (RuntimeException $error) {
    assert($error->getMessage() === 'Import row spool is unavailable.');
}
unset($failed);

$analysis = new ImportAnalysisResult('xlsx', ['사번'], ['sheet' => '급여대장'], $spool);
$snapshot = new ImportAnalysisSnapshot(
    $analysis->format,
    $analysis->headers,
    $analysis->metadata,
    $analysis->rows,
);
assert($snapshot->rows === $spool);
assert(interface_exists(QueuedImportExecution::class));
assert(interface_exists(BackgroundOperationStore::class));
assert(interface_exists(ImportAnalysisStore::class));
assert(interface_exists(SafeWorkbookInspector::class));
$reservation = new BackgroundOperationReservation('operation-1', true, true);
assert($reservation->operationId === 'operation-1');
assert($reservation->acquired && $reservation->matchesIdentity);

$multipleChoice = new MultipleChoiceDecision(
    key: 'invite_people',
    labelKey: 'fixture.import.invite_people',
    options: [
        new ChoiceOption('2', 'fixture.import.person', ['name' => 'Ada']),
        new ChoiceOption('3', 'fixture.import.person', ['name' => 'Grace']),
    ],
    defaultValues: ['2'],
);
assert($multipleChoice->toArray()['type'] === MultipleChoiceDecision::TYPE);
assert($multipleChoice->toArray()['default_values'] === ['2']);

$referenceIssue = ['issue' => ['kind' => 'reference_not_found', 'reference_kind' => 'leave_type', 'value' => 'Annual'], 'count' => 42];
assert((new ImportPlan(referenceIssues: [$referenceIssue]))->toArray()['reference_issues'] === [$referenceIssue]);

importContractMustFail(
    fn () => ImportContributionValidator::pipeline(new ResourceImportPipelineDefinition(
        resourceKey: 'fixture.bad_migration_stage',
        schema: TransferSchema::make()->field('name'),
        handlerClass: ResourceImportContractsPipeline::class,
        dataMigrationStage: new DataMigrationStageIdentity(
            stageKey: 'other.bad_stage',
            providerKey: 'ecount',
            targetKey: 'other',
        ),
    )),
    'outside its resource owner',
);

importContractMustFail(
    fn () => ImportContributionValidator::pipeline(new ResourceImportPipelineDefinition(
        resourceKey: 'fixture.duplicate_profile',
        schema: TransferSchema::make()->field('name'),
        handlerClass: ResourceImportContractsPipeline::class,
        sourceProfiles: [
            new ImportSourceProfile('ecount', 'fixture.sources.ecount', ['name' => ['성명']]),
            new ImportSourceProfile('ecount', 'fixture.sources.ecount', ['name' => ['성명']]),
        ],
    )),
    'declared more than once',
);

importContractMustFail(
    fn () => ImportContributionValidator::recipe(new ImportRecipeDefinition(
        resourceKey: 'Fixture Library',
        schema: TransferSchema::make()->field('name'),
        recipeClass: ResourceImportContractsRecipe::class,
    )),
    'is invalid',
);

importContractMustFail(
    fn () => ImportContributionValidator::pipeline(new ResourceImportPipelineDefinition(
        resourceKey: 'fixture.empty',
        schema: TransferSchema::make()->exportOnly('display_name'),
        handlerClass: ResourceImportContractsPipeline::class,
    )),
    'no importable columns',
);

importContractMustFail(
    fn () => ImportContributionValidator::pipeline(new ResourceImportPipelineDefinition(
        resourceKey: 'fixture.versionless',
        schema: TransferSchema::make()->field('name'),
        handlerClass: ResourceImportContractsPipeline::class,
        schemaVersion: 0,
    )),
    'positive schema version',
);

importContractMustFail(
    fn () => ImportContributionValidator::recipe(new ImportRecipeDefinition(
        resourceKey: 'fixture.bad_alias',
        schema: TransferSchema::make()->field('name'),
        recipeClass: ResourceImportContractsRecipe::class,
        columnAliases: ['missing' => ['없는열']],
    )),
    'unknown importable column',
);

importContractMustFail(
    fn () => ImportContributionValidator::recipe(new ImportRecipeDefinition(
        resourceKey: 'fixture.ambiguous_alias',
        schema: TransferSchema::make()->field('first')->field('second'),
        recipeClass: ResourceImportContractsRecipe::class,
        columnAliases: ['first' => ['Name'], 'second' => ['name']],
    )),
    'claimed by both',
);

importContractMustFail(
    fn () => ImportContributionValidator::pipeline(new ResourceImportPipelineDefinition(
        resourceKey: 'fixture.bad_fill',
        schema: TransferSchema::make()->field('amount'),
        handlerClass: ResourceImportContractsPipeline::class,
        fillRuleProposals: [new FillRuleProposal(
            key: 'currency',
            value: 'KRW',
            basisKey: 'fixture.fill.currency.basis',
        )],
    )),
    'unknown importable column',
);

importContractMustFail(
    fn () => ImportContributionValidator::pipelines([
        validPipelineDefinition(),
        validPipelineDefinition(),
    ]),
    'declared more than once',
);

importContractMustFail(
    fn () => ImportContributionValidator::portfolio(
        [new ImportRecipeDefinition(
            resourceKey: 'fixture.same_key',
            schema: TransferSchema::make()->field('name'),
            recipeClass: ResourceImportContractsRecipe::class,
        )],
        [new ResourceImportPipelineDefinition(
            resourceKey: 'fixture.same_key',
            schema: TransferSchema::make()->field('name'),
            handlerClass: ResourceImportContractsPipeline::class,
        )],
    ),
    'both a recipe and a pipeline',
);

fwrite(STDOUT, "Resource Import contracts are valid.\n");


assert(in_array('login_invitation.ensure', \Nexia\ResourceImport\ImportPipelineWire::WORK_CALLBACKS, true));
assert(in_array('person_gender.read', \Nexia\ResourceImport\ImportPipelineWire::WORK_CALLBACKS, true));
assert(in_array('person_gender.update', \Nexia\ResourceImport\ImportPipelineWire::WORK_CALLBACKS, true));
$wire = \Nexia\ResourceImport\ImportPipelineWire::definition(validPipelineDefinition());
assert(! array_key_exists('handlerClass', $wire));
assert(! array_key_exists('maxRows', $wire) && ! array_key_exists('maxUploadBytes', $wire));
$bounded = [...$wire, 'maxRows' => 100000, 'maxUploadBytes' => 1048576];
$restored = \Nexia\ResourceImport\ImportPipelineWire::restoreDefinition($bounded, ResourceImportContractsPipeline::class);
assert($restored->maxRows === 100000 && $restored->maxUploadBytes === 1048576);
foreach (['maxRows', 'maxUploadBytes'] as $key) {
    importContractMustFail(fn () => \Nexia\ResourceImport\ImportPipelineWire::restoreDefinition(
        [...$wire, $key => 0], ResourceImportContractsPipeline::class,
    ), 'Import limits must be positive.');
}
assert(\Nexia\ResourceImport\ImportPipelineWire::definition(
    \Nexia\ResourceImport\ImportPipelineWire::restoreDefinition($wire, ResourceImportContractsPipeline::class),
) === $wire);
foreach (['handlerClass', 'unknown'] as $field) {
    importContractMustFail(fn () => \Nexia\ResourceImport\ImportPipelineWire::restoreDefinition(
        [...$wire, $field => 'foreign.handler'], ResourceImportContractsPipeline::class,
    ), 'Invalid pipeline wire fields.');
}
$missing = $wire;
unset($missing['schema']);
importContractMustFail(fn () => \Nexia\ResourceImport\ImportPipelineWire::restoreDefinition(
    $missing, ResourceImportContractsPipeline::class,
), 'Invalid pipeline wire fields.');
$state = new \Nexia\ResourceImport\ImportBatchState(
    batchId: 'batch-1', stage: \Nexia\ResourceImport\ImportStage::Received, applyEligible: false,
    rowCount: 1, normalizedRows: [['key' => '001']],
);
$stateWire = \Nexia\ResourceImport\ImportPipelineWire::state($state);
assert(\Nexia\ResourceImport\ImportPipelineWire::state(
    \Nexia\ResourceImport\ImportPipelineWire::restoreState($stateWire),
) === $stateWire);
importContractMustFail(fn () => \Nexia\ResourceImport\ImportPipelineWire::restoreState(
    [...$stateWire, 'rowCount' => -1],
), 'Invalid pipeline result counts.');

// Optional result paging preserves legacy catalog fingerprints.
assert(! array_key_exists('resultRowsPath', $wire));
$paged = [...get_object_vars(validPipelineDefinition()), 'resultRowsPath' => '/api/fixture/imports/{batch}/rows'];
$pagedDefinition = new ResourceImportPipelineDefinition(...$paged);
$pagedWire = \Nexia\ResourceImport\ImportPipelineWire::definition($pagedDefinition);
assert(\Nexia\ResourceImport\ImportPipelineWire::restoreDefinition($pagedWire, ResourceImportContractsPipeline::class)->resultRowsPath === $paged['resultRowsPath']);
foreach (['https://example.test/{batch}/rows', '/api/fixture/../{batch}/rows', '/api/fixture/{batch}/rows?secret=1'] as $invalid) {
    importContractMustFail(fn () => ImportContributionValidator::pipeline(new ResourceImportPipelineDefinition(...[...$paged, 'resultRowsPath' => $invalid])), 'Import result rows require an App API path with a batch placeholder.');
}

foreach ([ImportRowDisposition::SKIPPED, ImportRowDisposition::NOT_PROCESSED] as $status) {
    $row = new ImportRowDisposition(row: 42, status: $status, values: []);
    assert($row->toArray()['status'] === $status);
}

// Login provisioning is a public, optional-profile contract independent of invitation mail.
$accountMethod = new ReflectionMethod(\Nexia\Identity\Contracts\PersonLoginAccounts::class, 'ensure');
assert((string) $accountMethod->getReturnType() === 'void');
assert($accountMethod->getNumberOfRequiredParameters() === 4);
assert($accountMethod->getParameters()[4]->getDefaultValue() === null);
assert($accountMethod->getParameters()[5]->getDefaultValue() === []);

// The opt-in changes only declared catalogs; legacy metadata remains byte-compatible.
assert(! array_key_exists('supportsWorkCheckpoint', $wire));
$checkpointedDefinition = new ResourceImportPipelineDefinition(...[...get_object_vars(validPipelineDefinition()), 'supportsWorkCheckpoint' => true]);
$checkpointedWire = \Nexia\ResourceImport\ImportPipelineWire::definition($checkpointedDefinition);
assert($checkpointedWire['supportsWorkCheckpoint'] === true);
assert(\Nexia\ResourceImport\ImportPipelineWire::restoreDefinition($checkpointedWire, ResourceImportContractsPipeline::class)->supportsWorkCheckpoint);

assert(! array_key_exists('supportsReadOnlyPlan', $wire));
assert(! \Nexia\ResourceImport\ImportPipelineWire::restoreDefinition($wire, ResourceImportContractsPipeline::class)->supportsReadOnlyPlan);
$readOnlyDefinition = new ResourceImportPipelineDefinition(...[...get_object_vars(validPipelineDefinition()), 'supportsReadOnlyPlan' => true]);
$readOnlyWire = \Nexia\ResourceImport\ImportPipelineWire::definition($readOnlyDefinition);
assert($readOnlyWire['supportsReadOnlyPlan'] === true);
assert(\Nexia\ResourceImport\ImportPipelineWire::restoreDefinition($readOnlyWire, ResourceImportContractsPipeline::class)->supportsReadOnlyPlan);

assert(! array_key_exists('workConflictGroup', $wire));
$groupedDefinition = new ResourceImportPipelineDefinition(...[...get_object_vars(validPipelineDefinition()), 'workConflictGroup' => 'ledger']);
$groupedWire = \Nexia\ResourceImport\ImportPipelineWire::definition($groupedDefinition);
assert($groupedWire['workConflictGroup'] === 'ledger');
assert(\Nexia\ResourceImport\ImportPipelineWire::restoreDefinition($groupedWire, ResourceImportContractsPipeline::class)->workConflictGroup === 'ledger');
importContractMustFail(fn () => \Nexia\ResourceImport\ImportPipelineWire::restoreDefinition([...$groupedWire, 'workConflictGroup' => 'ledger.*'], ResourceImportContractsPipeline::class), 'conflict group');
