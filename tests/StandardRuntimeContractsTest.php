<?php

declare(strict_types=1);

use Nexia\Actions\ActionExecutionContract;
use Nexia\Approval\ApprovalCaseSummary;
use Nexia\AppRuntime\CatalogValidationException;
use Nexia\AppRuntime\OperationFailure;
use Nexia\AppRuntime\RuntimeDependencyPolicy;
use Nexia\AppRuntime\RuntimeRequirements;
use Nexia\ResourceReference\ResourceRef;
use Nexia\Settings\SettingDefinition;

require dirname(__DIR__).'/vendor/autoload.php';

$caseArguments = [1, 'case', 'approved', new ResourceRef('sample', 'sample.request', '1', 'Request'),
    'sample.request.submit', '1', 'sample', 'sample.request', 'submit', 'document'];
assert((new ApprovalCaseSummary(...$caseArguments))->completedAt === null);
$completedAt = '2026-12-02T09:30:00+09:00';
assert((new ApprovalCaseSummary(...$caseArguments, completedAt: $completedAt))->completedAt === $completedAt);

$response = ['data' => ['updated' => 5, 'failed' => 2]];
$failure = new OperationFailure('validate_item', 'item_access_denied', count: 2, httpStatus: 403);
$reported = OperationFailure::with($response, 'batch_update', $failure);
assert($reported === $response + ['__nexia_operation_failure' => [
    'operation' => 'batch_update',
    'reasons' => [['stage' => 'validate_item', 'code' => 'item_access_denied', 'count' => 2, 'http_status' => 403]],
]]);
assert(OperationFailure::with($response, 'batch_update') === $response);
assert(OperationFailure::with($response, 'invalid operation', $failure) === $response);
assert(OperationFailure::with($response, 'batch_update', new OperationFailure('validate_item', 'message with spaces')) === $response);
assert(OperationFailure::with([1, 2], 'batch_update', $failure) === [1, 2]);
assert(OperationFailure::with($reported, 'another_operation', $failure) === $reported);
assert(OperationFailure::with($response, 'batch_update', new OperationFailure('validate_item', 'item_invalid', 0, 200))
    ['__nexia_operation_failure']['reasons'] === [['stage' => 'validate_item', 'code' => 'item_invalid']]);
assert(count(OperationFailure::with($response, 'batch_update', ...array_fill(0, 9, $failure))
    ['__nexia_operation_failure']['reasons']) === 8);

$phpConstraint = json_decode(file_get_contents(dirname(__DIR__).'/composer.json'), true, 512, JSON_THROW_ON_ERROR)['require']['php'];
foreach (['8.4.27' => false, '8.4.28' => false, '8.5.12' => true, '8.5.13' => true,
    '8.4.26' => false, '8.5.0' => false, '8.5.11' => false, '9.0.0' => false] as $version => $allowed) {
    assert(\Composer\Semver\Semver::satisfies($version, $phpConstraint) === $allowed);
}

$rejects = static function (Closure $operation): void {
    try {
        $operation();
    } catch (CatalogValidationException|InvalidArgumentException|TypeError) {
        return;
    }
    throw new RuntimeException('Unsupported declaration was accepted.');
};
$requirements = ['schema_version' => 1, 'runtime' => RuntimeRequirements::RUNTIME,
    'contracts' => RuntimeRequirements::CONTRACTS, 'required_capabilities' => RuntimeRequirements::CAPABILITIES,
    'optional_capabilities' => [], 'integrations' => []];
assert(RuntimeRequirements::validate($requirements, 'sample') === $requirements);
$personGenderRequirements = [...$requirements, 'required_capabilities' => ['person.gender']];
assert(RuntimeRequirements::validate($personGenderRequirements, 'people') === $personGenderRequirements);
// Shared metadata parsing must not choose the sandbox host for a Composer host.
foreach ([['runtime' => 'another-runtime'], ['contracts' => ['catalog' => 2]],
    ['required_capabilities' => ['jobs.execute']], ['integrations' => [
        ['app' => 'other', 'kind' => 'event', 'key' => 'other.changed', 'version' => '1.0', 'required' => true],
    ]]] as $unsupported) {
    $declaration = [...$requirements, ...$unsupported];
    if (RuntimeRequirements::validateDeclaration($declaration, 'sample') !== $declaration) {
        throw new RuntimeException('Declaration parsing changed host requirements.');
    }
    $manifest = ['schema_version' => '2', 'runtime' => 'laravel',
        'app' => ['app_key' => 'sample'], 'platform' => $declaration];
    $parsed = (new \Nexia\AppRuntime\AppPackageMetadataReader)->declarationFromJson(
        '{"name":"example/sample"}', json_encode($manifest, JSON_THROW_ON_ERROR),
    );
    if ($parsed['platform'] !== $declaration) {
        throw new RuntimeException('Shared metadata reader applied sandbox support policy.');
    }
    $rejects(fn () => RuntimeRequirements::validate($declaration, 'sample'));
}
$rejects(fn () => RuntimeRequirements::validateDeclaration([...$requirements, 'contracts' => ['catalog' => '1']], 'sample'));
$rejects(fn () => RuntimeRequirements::validateDeclaration([...$requirements, 'runtime' => null], 'sample'));

$rejects(fn () => RuntimeRequirements::validate([...$requirements, 'required_capabilities' => ['jobs.execute']], 'sample'));
$rejects(fn () => RuntimeRequirements::validate([...$requirements, 'runtime' => 'other'], 'sample'));
$rejects(fn () => RuntimeRequirements::validate([...$requirements, 'contracts' => ['catalog' => 2]], 'sample'));
$rejects(fn () => RuntimeRequirements::validate([...$requirements, 'integrations' => [
    ['app' => 'other', 'kind' => 'event', 'key' => 'other.changed', 'version' => '1.0', 'required' => true],
]], 'sample'));
$app = ['require' => ['nexia-cloud-os/sdk-laravel' => '^0.7.0'], 'autoload' => ['psr-4' => ['Nexia\\Apps\\Example\\Sample\\' => 'src/']]];
$lock = ['packages' => [['name' => 'nexia-cloud-os/sdk-laravel', 'version' => '0.7.0']],
    'packages-dev' => [['name' => 'pestphp/pest', 'version' => '4.7.8']]];
RuntimeDependencyPolicy::validate($app, $lock);
$one = $lock;
$one['packages'][0]['version'] = '1.0.0';
$sdkName = 'nexia-cloud-os/sdk-laravel';
RuntimeDependencyPolicy::validate([...$app, 'require' => [$sdkName => '^1.0']], $one);
foreach (['*', '^0.15 || ^1.0', '>=1.0', '^1.0 || ^2.0'] as $ambiguous) {
    $rejects(fn () => RuntimeDependencyPolicy::validate([...$app, 'require' => [$sdkName => $ambiguous]], $one));
}
$two = $lock;
$two['packages'][0]['version'] = 'v2.0.0';
$twoApp = [...$app, 'require' => [$sdkName => '^2.0']];
RuntimeDependencyPolicy::validate($twoApp, $two);
foreach (['*', '^1.0 || ^2.0', '^0.15 || ^2.0', '>=2.0', '^2.0 || ^3.0'] as $ambiguous) {
    $rejects(fn () => RuntimeDependencyPolicy::validate([...$app, 'require' => [$sdkName => $ambiguous]], $two));
    $rejects(fn () => RuntimeDependencyPolicy::validate([...$twoApp, 'require-dev' => [$sdkName => $ambiguous]], $two, true));
}
$renamedLock = $lock;
$renamedLock['packages'][0]['replace'] = ['nexia/sdk-laravel' => 'self.version', 'amuzcorp/nexia-app-sdk-laravel' => 'self.version'];
foreach (array_keys($renamedLock['packages'][0]['replace']) as $oldName) {
    $legacyApp = [...$app, 'require' => [$oldName => '^0.7.0']];
    $rejects(fn () => RuntimeDependencyPolicy::validate($legacyApp, $renamedLock));
    $rejects(fn () => RuntimeDependencyPolicy::validate([...$legacyApp, 'require' => [$oldName => '^0.6.0']], $renamedLock));
    $rejects(fn () => RuntimeDependencyPolicy::validate($legacyApp, $lock));
    $untrustedLock = $renamedLock;
    $untrustedLock['packages'][0]['name'] = 'example/fake-sdk';
    $rejects(fn () => RuntimeDependencyPolicy::validate($legacyApp, $untrustedLock));
    $wildcardLock = $renamedLock;
    $wildcardLock['packages'][0]['replace'][$oldName] = '*';
    $rejects(fn () => RuntimeDependencyPolicy::validate($legacyApp, $wildcardLock));
}
$rejects(fn () => RuntimeDependencyPolicy::validate([...$app, 'require' => [...$app['require'], 'example/unapproved' => '*']], $lock));
$rejects(fn () => RuntimeDependencyPolicy::validate([...$app, 'require' => ['nexia-cloud-os/sdk-laravel' => '^0.6.0']], $lock));
$rejects(fn () => RuntimeDependencyPolicy::validate([...$app, 'require' => [...$app['require'], 'pestphp/pest' => '^4.0']], $lock));
RuntimeDependencyPolicy::validate([...$app, 'require-dev' => ['pestphp/pest' => '^4.0']], $lock, true);
$rejects(fn () => RuntimeDependencyPolicy::validate([...$app, 'require-dev' => ['example/unapproved' => '*']], $lock, true));
$rejects(fn () => RuntimeDependencyPolicy::validate([...$app, 'autoload' => ['files' => ['bootstrap.php']]], $lock));
$secret = new SettingDefinition('sample.token', 'app', 'string', 'Backend token.', 'sample.settings.manage', secret: true);
SettingDefinition::validateCatalog([$secret->toArray()], 'sample', ['sample.settings.manage']);
$rejects(fn () => new SettingDefinition('sample.token', 'app', 'string', 'Token.', 'sample.settings.manage', secret: true, default: 'SENTINEL'));
$rejects(fn () => new SettingDefinition('sample.token', 'app', 'string', 'Token.', 'sample.settings.manage', secret: true, frontend: true));
$rejects(fn () => SettingDefinition::validateCatalog([$secret->toArray(), $secret->toArray()], 'sample', ['sample.settings.manage']));
$rejects(fn () => SettingDefinition::validateCatalog([$secret->toArray()], 'other', ['sample.settings.manage']));
$rejects(fn () => SettingDefinition::validateCatalog([[...$secret->toArray(), 'value' => 'SENTINEL']], 'sample', ['sample.settings.manage']));
assert(! str_contains(json_encode($secret->toArray(), JSON_THROW_ON_ERROR), 'SENTINEL'));
$action = new ActionExecutionContract;
assert(ActionExecutionContract::fromArray($action->toArray())->toArray() === $action->toArray());
$synchronous = new ActionExecutionContract(available: true);
assert(ActionExecutionContract::fromArray($synchronous->toArray())->toArray() === $synchronous->toArray());
$rejects(fn () => new ActionExecutionContract(available: true, mode: 'async'));
$rejects(fn () => new ActionExecutionContract(available: true, concurrency: 'none'));
$rejects(fn () => new ActionExecutionContract(available: true, replay: 'none'));
$definition = static fn (?array $schema) => new \Nexia\Actions\ActionDefinition(
    key: 'complete', permission: 'sample.note.update', method: 'POST', path: '/api/sample/notes/{note}/complete',
    inputSchema: $schema, targetParameter: 'note', execution: $synchronous,
);
$rejects(fn () => $definition(null));
$rejects(fn () => $definition(['type' => 'object', 'properties' => ['record_version' => ['type' => 'integer', 'minimum' => 1]]]));
$versioned = $definition(['type' => 'object', 'properties' => ['record_version' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['record_version']]);
$catalog = ['app_key' => 'sample', 'requirements' => $requirements,
    'permissions' => [['key' => 'sample.note.update', 'lifecycle' => 'active']],
    'resources' => [['key' => 'sample.note']],
    'actions' => [['key' => 'sample.note.complete', 'resource_key' => 'sample.note', 'definition' => [
        'permission' => 'sample.note.update', 'method' => 'POST', 'path' => '/api/sample/notes/{note}/complete',
    ]]],
    'route_bindings' => [['key' => 'sample.note.complete', 'operation' => 'action', 'method' => 'POST', 'path' => '/api/sample/notes/{note}/complete']]];
\Nexia\AppRuntime\StandardCatalogPolicy::validate($catalog);
$metadataAction = ['key' => 'complete', 'permission' => 'sample.note.update', 'effect' => 'read',
    'input_schema' => ['type' => 'object', 'properties' => ['contract' => ['type' => 'boolean']]]];
$metadataOnly = [...$catalog, 'resources' => [], 'contracts' => [[
    'key' => 'sample.note', 'version' => '1.0', 'actions' => [$metadataAction], 'events' => [],
]], 'actions' => [[...$catalog['actions'][0], 'definition' => [...$catalog['actions'][0]['definition'], ...$metadataAction]]]];
\Nexia\AppRuntime\StandardCatalogPolicy::validate($metadataOnly);
foreach ([['permission' => 'sample.note.other'], ['effect' => 'mutate'], ['input_schema' => null]] as $change) {
    $bad = $metadataOnly;
    $bad['contracts'][0]['actions'][0] = [...$metadataAction, ...$change];
    $rejects(fn () => \Nexia\AppRuntime\StandardCatalogPolicy::validate($bad));
}
$bad = $metadataOnly;
$bad['contracts'][0]['actions'] = [];
$rejects(fn () => \Nexia\AppRuntime\StandardCatalogPolicy::validate($bad));
$executable = [...$catalog, 'actions' => [[...$catalog['actions'][0], 'definition' => $versioned->toArray()]]];
\Nexia\AppRuntime\StandardCatalogPolicy::validate($executable);
try {
    \Nexia\AppRuntime\StandardCatalogPolicy::validate([...$executable, 'requirements' => [
        ...$requirements, 'required_capabilities' => ['resource.catalog', 'action.catalog'],
    ]]);
    throw new RuntimeException('Executable Action without host capability was accepted.');
} catch (\Nexia\AppRuntime\CatalogValidationException) {
}
\Nexia\AppRuntime\StandardCatalogPolicy::validate([...$catalog, 'contracts' => [[
    'key' => 'sample.note', 'version' => '1.1', 'actions' => [],
    'events' => [['key' => 'sample.note.changed', 'schema_version' => 2]],
]], 'standalone_events' => [['key' => 'sample.note.published', 'schema_version' => 2]]]);
foreach ([
    ['contracts' => [['key' => 'sample.note', 'version' => '', 'actions' => [], 'events' => []]]],
    ['standalone_events' => [['key' => 'sample.note.published', 'schema_version' => 0]]],
] as $unsupported) {
    $rejects(fn () => \Nexia\AppRuntime\StandardCatalogPolicy::validate([...$catalog, ...$unsupported]));
}
foreach ([['route_bindings' => []], ['permissions' => []], ['resources' => []],
    ['route_bindings' => [$catalog['route_bindings'][0], $catalog['route_bindings'][0]]]] as $invalid) {
    try {
        \Nexia\AppRuntime\StandardCatalogPolicy::validate([...$catalog, ...$invalid]);
        throw new RuntimeException('Invalid Catalog reference was accepted.');
    } catch (\Nexia\AppRuntime\CatalogValidationException) {
    }
}

$batchSchema = ['type' => 'object', 'properties' => [
    'ids' => ['type' => 'array', 'items' => ['type' => 'string']],
    'record_versions' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer', 'minimum' => 1]],
], 'required' => ['ids', 'record_versions']];
foreach (['atomic', 'partial'] as $policy) {
    $batch = new \Nexia\Actions\ActionDefinition('complete_many', 'sample.note.update', 'POST', '/api/sample/notes/complete',
        inputSchema: $batchSchema, targets: \Nexia\Actions\ActionTargets::Many, targetParameter: 'ids',
        execution: new ActionExecutionContract(available: true, batchPolicy: $policy));
    assert(\Nexia\Actions\ActionDefinition::fromArray($batch->toArray())->toArray() === $batch->toArray());
}
$rejects(fn () => new \Nexia\Actions\ActionDefinition('complete_many', 'sample.note.update', 'POST', '/api/sample/notes/complete',
    inputSchema: $batchSchema, targets: \Nexia\Actions\ActionTargets::Many, targetParameter: 'ids', execution: $synchronous));
$rejects(fn () => new ActionExecutionContract(available: true, batchPolicy: 'implicit'));

// Public reference conditions must be declared even for legacy catalogs without requirements.
$queryContract = ['key' => 'sample.note', 'fields' => ['name' => ['type' => 'string']],
    'query' => ['resolve' => true, 'paged' => true, 'filterable' => [],
        'sortable' => ['public_id', 'created_at'], 'searchable' => ['name']]];
$issues = \Nexia\AppRuntime\ResourceQueryDiagnostics::issues([$queryContract]);
assert(array_column($issues, 'field') === ['contracts.sample.note.query.sortable.public_id', 'contracts.sample.note.query.sortable.created_at']);
assert(array_unique(array_column($issues, 'rule')) === ['query_field_undeclared']);
foreach ([['contracts' => [$queryContract]], [...$catalog, 'contracts' => [$queryContract]]] as $invalid) {
    try {
        \Nexia\AppRuntime\StandardCatalogPolicy::validate($invalid);
        throw new RuntimeException('Undeclared public query fields were accepted.');
    } catch (CatalogValidationException $error) {
        assert($error->issues === $issues);
    }
}
$queryContract['fields']['public_id'] = ['type' => 'string'];
$queryContract['fields']['created_at'] = ['type' => 'string'];
assert(\Nexia\AppRuntime\ResourceQueryDiagnostics::issues([$queryContract]) === []);
$queryContract['query']['sortable'][] = 'public_id';
assert(\Nexia\AppRuntime\ResourceQueryDiagnostics::issues([$queryContract])[0]['rule'] === 'query_duplicate');
$queryContract['query']['paged'] = false;
assert(in_array('query_requires_paged', array_column(\Nexia\AppRuntime\ResourceQueryDiagnostics::issues([$queryContract]), 'rule'), true));
$queryContract['query']['paged'] = true;
$queryContract['query']['resolve'] = false;
assert(in_array('query_requires_resolve', array_column(\Nexia\AppRuntime\ResourceQueryDiagnostics::issues([$queryContract]), 'rule'), true));
$queryContract['query']['sortable'] = ["unsafe\033[2J"];
assert(! str_contains(json_encode(\Nexia\AppRuntime\ResourceQueryDiagnostics::issues([$queryContract])), 'unsafe'));

echo "Standard Runtime declaration and dependency policies passed.\n";

$lists = [
    ['key' => 'sample.note', 'operation' => 'list', 'method' => 'GET', 'path' => '/api/sample/notes'],
    ['key' => 'sample.note', 'operation' => 'list', 'method' => 'GET', 'path' => '/api/legal-entities/{legalEntity}/sample/notes'],
];
\Nexia\AppRuntime\StandardCatalogPolicy::validate([...$catalog,
    'route_bindings' => [...$catalog['route_bindings'], ...$lists]]);
foreach ([[$lists[0], $lists[0]], [[...$lists[0], 'method' => 'POST']],
    [[...$lists[0], 'operation' => 'read'], [...$lists[1], 'operation' => 'read']]] as $invalidBindings) {
    $rejects(fn () => \Nexia\AppRuntime\StandardCatalogPolicy::validate([...$catalog,
        'route_bindings' => [...$catalog['route_bindings'], ...$invalidBindings]]));
}


$attribute = new ReflectionClass(\Nexia\AppRuntime\BatchableRead::class);
assert($attribute->getAttributes(Attribute::class)[0]->newInstance()->flags === Attribute::TARGET_METHOD);
assert($attribute->newInstance() instanceof \Nexia\AppRuntime\BatchableRead);

$archive = new \Nexia\AppRuntime\ArchivedSeedVersion(4);
$data = ['seeders' => ['Example'], 'sources' => ['src/Example.php' => 'original']];
$entry = $archive->inventory(1, json_encode($data));
assert($entry['replaced_by'] === 4 && $entry['files']['src/Example.php'] === hash('sha256', 'original'));
foreach ([[4, $data], [1, []], [1, ['sources' => ['../X.php' => 'x']] + $data], [1, ['seeders' => []] + $data]] as [$version, $input]) {
    $rejects(fn () => $archive->inventory($version, json_encode($input)));
}
