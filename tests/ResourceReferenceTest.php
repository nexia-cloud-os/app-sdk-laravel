<?php

declare(strict_types=1);

use Nexia\Foundation\WorkforceAssignments;
use Nexia\Identity\Contracts\Actor;
use Nexia\Organization\Contracts\LegalEntity;
use Nexia\Organization\Contracts\OperatingUnit;
use Nexia\ResourceReference\Contracts\ResourceReferenceBatchResolutionContribution;
use Nexia\ResourceReference\Contracts\ResourceReferenceSearchContribution;
use Nexia\ResourceReference\Contracts\ResourceReferenceSelections;
use Nexia\ResourceReference\PartySelectionConstraint;
use Nexia\ResourceReference\PartySelectionEligibility;
use Nexia\ResourceReference\PartySelectionType;
use Nexia\ResourceReference\ReferenceStatus;
use Nexia\ResourceReference\ResolvedResourceReference;
use Nexia\ResourceReference\ResourceRef;
use Nexia\ResourceReference\ResourceReferencePage;
use Nexia\ResourceReference\ResourceReferenceResolutionContext;
use Nexia\ResourceReference\ResourceReferenceSelectionContext;
use Nexia\ResourceReference\ResourceReferenceSelectionPage;
use Nexia\ResourceReference\ResourceReferenceSelectionResult;
use Nexia\ResourceReference\RestrictedResourceReferenceProvider;

require dirname(__DIR__).'/vendor/autoload.php';

$reference = new ResourceRef(
    appKey: 'sample-owner',
    resourceKey: 'sample-owner.worker',
    resourceId: 'worker-01',
    display: 'Worker 01',
    href: '/apps/sample-owner/workers/worker-01',
);

if ($reference->toArray() !== [
    'app_key' => 'sample-owner',
    'resource_key' => 'sample-owner.worker',
    'resource_id' => 'worker-01',
    'display' => 'Worker 01',
    'href' => '/apps/sample-owner/workers/worker-01',
] || ResourceRef::fromArray($reference->toArray()) != $reference
    || ResourceRef::hasCanonicalIdentity('sample-owner', 'sample-other.item')
    || ResourceRef::hasCanonicalIdentity('sample-owner', 'sample-owner.worker..assignment')
    || ! ResourceRef::hasCanonicalIdentity('operating_unit', 'operating_unit.structure')
    || ResourceRef::hasCanonicalReference('sample-owner', 'sample-owner.worker', str_repeat('w', 256))
) {
    throw new RuntimeException('Resource reference contract changed unexpectedly.');
}

try {
    new ResourceRef('Sample-Owner', 'sample-owner.worker', 'worker-01', 'Worker 01');
    throw new RuntimeException('ResourceRef must reject a non-canonical app key.');
} catch (InvalidArgumentException) {
    // Expected validation failure.
}

$resolved = new ResolvedResourceReference(
    appKey: 'sample-owner',
    resourceKey: 'sample-owner.worker',
    resourceId: 'worker-01',
    display: 'Worker 01',
    href: '/apps/sample-owner/workers/worker-01',
    fields: ['worker_number' => 'W-001', 'tags' => ['active']],
    asOf: new DateTimeImmutable('2026-07-27T10:00:00+09:00'),
    revision: 3,
    state: 'active',
);
assert(ResolvedResourceReference::fromSnapshot($resolved->snapshot())->snapshot() === $resolved->snapshot());
foreach ([['content_hash' => str_repeat('0', 64)], ['protected_values' => ['secret' => 'never']], ['schema_version' => 2]] as $invalid) {
    try {
        ResolvedResourceReference::fromSnapshot([...$resolved->snapshot(), ...$invalid]);
        throw new RuntimeException('Invalid snapshot accepted.');
    } catch (InvalidArgumentException) {
    }
}
$secret = 'protected-calendar-secret';
$protectedResolved = new ResolvedResourceReference(
    appKey: 'sample-owner',
    resourceKey: 'sample-owner.worker',
    resourceId: 'worker-01',
    display: 'Worker 01',
    href: '/apps/sample-owner/workers/worker-01',
    fields: ['worker_number' => 'W-001', 'tags' => ['active']],
    asOf: new DateTimeImmutable('2026-07-27T10:00:00+09:00'),
    revision: 3,
    state: 'active',
    protectedValues: ['calendar_token' => $secret],
);

$partySelection = PartySelectionConstraint::fromArray([
    'eligibility' => 'active_legal_entity_member',
    'types' => ['person', 'organization'],
]);
$actor = new class implements Actor
{
    public string $id = 'actor-public-id';

    public function key(): int|string
    {
        return 7;
    }

    public function publicId(): string
    {
        return $this->id;
    }

    public function displayLabel(): string
    {
        return 'Actor';
    }

    public function partyKey(): int|string|null
    {
        return 11;
    }

    public function isVerified(): bool
    {
        return true;
    }
};
$legalEntity = new class implements LegalEntity
{
    public string $id = 'legal-entity-public-id';

    public function key(): int|string
    {
        return 3;
    }

    public function publicId(): string
    {
        return $this->id;
    }

    public function displayLabel(): string
    {
        return 'Legal Entity';
    }

    public function code(): string
    {
        return 'LE';
    }

    public function partyPublicId(): ?string
    {
        return 'party-public-id';
    }

    public function isActiveOrganization(): bool
    {
        return true;
    }
};
$operatingUnit = new class implements OperatingUnit
{
    public function key(): int|string
    {
        return 5;
    }

    public function publicId(): string
    {
        return 'operating-unit-public-id';
    }

    public function displayLabel(): string
    {
        return 'Operating Unit';
    }

    public function parentKey(): int|string|null
    {
        return null;
    }

    public function code(): string
    {
        return 'OU';
    }

    public function classification(): string
    {
        return 'department';
    }

    public function accentColor(): ?string
    {
        return null;
    }
};
$resolutionContext = new ResourceReferenceResolutionContext(
    legalEntity: $legalEntity,
    actor: $actor,
    asOf: new DateTimeImmutable('2026-09-05T00:00:00+09:00'),
    purpose: 'sample.resolve',
    operatingUnit: $operatingUnit,
);
$boundedResolutionContext = new ResourceReferenceResolutionContext(
    legalEntity: $legalEntity,
    actor: $actor,
    asOf: new DateTimeImmutable('2026-09-05T00:00:00+09:00'),
    purpose: 'sample.resolve.protected',
    operatingUnit: $operatingUnit,
    includeProtectedValues: true,
    effectiveThrough: new DateTimeImmutable('2026-09-30T23:59:59+09:00'),
    filters: ['status' => ['ready', 'needs_review']],
    sort: '-employee',
);
$selectionContext = new ResourceReferenceSelectionContext(
    consumerResourceKey: 'sample.expense_report',
    consumerField: 'owner_party_public_id',
    targetResourceKey: 'directory.party',
    actor: $actor,
    legalEntity: $legalEntity,
    asOf: new DateTimeImmutable('2026-09-05T00:00:00+09:00'),
    operatingUnit: $operatingUnit,
);
$tenantSelectionContext = new ResourceReferenceSelectionContext(
    consumerResourceKey: 'sample.tenant_record',
    consumerField: 'owner_party_public_id',
    targetResourceKey: 'directory.party',
    actor: $actor,
    legalEntity: null,
    asOf: new DateTimeImmutable('2026-09-05T00:00:00+09:00'),
);
$selectionPage = new ResourceReferenceSelectionPage(
    ReferenceStatus::Available,
    new ResourceReferencePage([$resolved], 1, 1, 25, 1),
);

if ($partySelection->toArray() !== [
    'types' => ['person', 'organization'],
    'eligibility' => 'active_legal_entity_member',
] || $partySelection->types !== [PartySelectionType::Person, PartySelectionType::Organization]
    || $partySelection->eligibility !== PartySelectionEligibility::ActiveLegalEntityMember
    || $selectionContext->consumerField !== 'owner_party_public_id'
    || ! $selectionContext->forWrite
    || $tenantSelectionContext->legalEntity !== null
    || $resolutionContext->includeProtectedValues
    || $resolutionContext->effectiveThrough !== null
    || ! $boundedResolutionContext->includeProtectedValues
    || $boundedResolutionContext->effectiveThrough?->format('Y-m-d') !== '2026-09-30'
    || $boundedResolutionContext->filters !== ['status' => ['ready', 'needs_review']]
    || $boundedResolutionContext->sort !== '-employee'
    || $selectionPage->page->items !== [$resolved]
    || ! interface_exists(ResourceReferenceSelections::class)
    || (new ResourceReferenceSelectionResult(ReferenceStatus::Available, $resolved))->reference !== $resolved) {
    throw new RuntimeException('Declared Resource Reference selection contracts changed unexpectedly.');
}

try {
    new ResourceReferenceResolutionContext(
        legalEntity: $legalEntity,
        actor: $actor,
        asOf: new DateTimeImmutable('2026-09-05T00:00:00+09:00'),
        purpose: 'sample.resolve.inverted',
        effectiveThrough: new DateTimeImmutable('2026-09-04T23:59:59+09:00'),
    );
    throw new RuntimeException('Resource Reference resolution must reject an inverted effective interval.');
} catch (InvalidArgumentException) {
    // Expected contract validation.
}

foreach ([
    fn () => new ResourceReferenceSelectionResult(ReferenceStatus::Disabled, $resolved),
    fn () => new ResourceReferenceSelectionPage(
        ReferenceStatus::Disabled,
        new ResourceReferencePage([$resolved], 1, 1, 25, 1),
    ),
] as $invalidSelection) {
    try {
        $invalidSelection();
        throw new RuntimeException('Contradictory Resource Reference selection values must be rejected.');
    } catch (InvalidArgumentException) {
        // Expected contract validation.
    }
}

try {
    new ResolvedResourceReference(
        appKey: 'sample-owner',
        resourceKey: 'sample-owner.worker',
        resourceId: str_repeat('w', 256),
        display: 'Worker 1',
        href: null,
        fields: [],
        asOf: new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
    );
    throw new RuntimeException('ResolvedResourceReference must reject an oversized resource id.');
} catch (InvalidArgumentException) {
    // Expected validation failure.
}

try {
    new ResolvedResourceReference(
        appKey: 'sample-owner',
        resourceKey: 'sample-owner.worker',
        resourceId: 'worker-1',
        display: 'Worker 1',
        href: null,
        fields: [],
        asOf: new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
        revision: -1,
    );
    throw new RuntimeException('ResolvedResourceReference must reject a negative revision.');
} catch (InvalidArgumentException) {
    // Expected validation failure.
}
$invalidResolvedValues = static fn (array $fields, array $protectedValues = []): ResolvedResourceReference => new ResolvedResourceReference(
    appKey: 'sample-owner',
    resourceKey: 'sample-owner.worker',
    resourceId: 'worker-1',
    display: 'Worker 1',
    href: null,
    fields: $fields,
    asOf: new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
    protectedValues: $protectedValues,
);
foreach ([
    fn () => $invalidResolvedValues(['invalid' => new stdClass]),
    fn () => $invalidResolvedValues([], ['invalid' => new stdClass]),
    fn () => $invalidResolvedValues(['invalid']),
    fn () => $invalidResolvedValues([], ['invalid']),
] as $invalidValues) {
    try {
        $invalidValues();
        throw new RuntimeException('ResolvedResourceReference safe and protected fields must reject non-JSON values.');
    } catch (InvalidArgumentException) {
        // Expected contract validation.
    }
}
$snapshot = $resolved->snapshot();
$protectedSnapshot = $protectedResolved->snapshot();
$nativeSerialization = serialize($protectedResolved);
$restoredProtected = unserialize($nativeSerialization);
ob_start();
var_dump($protectedResolved);
$debugDump = (string) ob_get_clean();
$ordinarySurfaces = [
    json_encode($protectedResolved, JSON_THROW_ON_ERROR),
    $nativeSerialization,
    var_export($protectedResolved, true),
    print_r($protectedResolved, true),
    $debugDump,
];

if ($resolved->reference() !== $reference->toArray()
    || $snapshot['reference'] !== $reference->toArray()
    || $snapshot['revision'] !== 3
    || $snapshot['status'] !== 'active'
    || ! preg_match('/^[a-f0-9]{64}$/', $snapshot['content_hash'])
    || $resolved->hasProtectedValues()
    || $resolved->protectedValues() !== []
    || $protectedResolved->protectedValues() !== ['calendar_token' => $secret]
    || ! $protectedResolved->hasProtectedValues()
    || array_key_exists('protectedValues', get_object_vars($protectedResolved))
    || $protectedSnapshot !== $snapshot
    || ! $restoredProtected instanceof ResolvedResourceReference
    || $restoredProtected->snapshot() !== $snapshot
    || $restoredProtected->hasProtectedValues()
    || $restoredProtected->protectedValues() !== []
    || array_any($ordinarySurfaces, static fn (string $output): bool => str_contains($output, $secret))
    || ResourceReferencePage::empty(0, 0) != new ResourceReferencePage([], 1, 1, 1, 0)
) {
    throw new RuntimeException('Resolved resource reference contracts changed unexpectedly.');
}

try {
    new ResourceReferencePage([$reference], 1, 1, 25, 1);
    throw new RuntimeException('ResourceReferencePage must reject unresolved references.');
} catch (InvalidArgumentException) {
    // Expected validation failure.
}

try {
    new ResourceReferencePage([], 1, 2, 25, 0);
    throw new RuntimeException('ResourceReferencePage must reject contradictory totals.');
} catch (InvalidArgumentException) {
    // Expected validation failure.
}

$rangeQueries = array_map(static fn ($i): string => 'worker-'.$i, range(1, 201));
$rangeReference = static fn (string $id, string $date = '2026-09-23'): array => (new ResolvedResourceReference(
    'sample-owner', 'sample-owner.worker', $id, 'Synthetic worker', null, [], new DateTimeImmutable($date),
))->snapshot();
$from = new DateTimeImmutable('2026-01-01');
$until = new DateTimeImmutable('2026-12-31');
$complete = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use ($resolved) {
    if ($body['method'] !== 'searchCompleteEffectiveRange' || $body['queries'] !== ['first', 'second']) {
        throw new RuntimeException('Complete range request changed unexpectedly.');
    }
    return [$resolved->snapshot()];
});
$unsupported = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => null);
$invalidComplete = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => [$resolved->snapshot(), $resolved->snapshot()]);
$completeFrom = new DateTimeImmutable('2026-01-01');
$completeUntil = new DateTimeImmutable('2026-12-31');
$completeStandard = $complete->query('sample-owner.worker', $resolutionContext)->searches(['first', 'second'])
    ->effectiveRange($completeFrom, $completeUntil)->complete()->get();
assert($completeStandard['status'] === 'success' && $completeStandard['data'][0]->snapshot() === $resolved->snapshot());
$completeUnavailable = $unsupported->query('sample-owner.worker', $resolutionContext)->searches(['first'])
    ->effectiveRange($completeFrom, $completeUntil)->complete()->get();
assert($completeUnavailable['status'] === 'error' && $completeUnavailable['error']['code'] === 'COMPLETE_RANGE_UNAVAILABLE');
$emptyComplete = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => []);
$emptyCompleteResult = $emptyComplete->query('sample-owner.worker', $resolutionContext)->searches(['first'])
    ->effectiveRange($completeFrom, $completeUntil)->complete()->get();
assert($emptyCompleteResult['status'] === 'success' && $emptyCompleteResult['data'] === []);
assert($invalidComplete->query('sample-owner.worker', $resolutionContext)->searches(['first'])
    ->effectiveRange($completeFrom, $completeUntil)->complete()->get()['error']['code'] === 'QUERY_FAILED');
assert($complete->query('sample-owner.worker', $resolutionContext)->searches([])->effectiveRange($completeFrom, $completeUntil)
    ->complete()->get()['error']['code'] === 'INVALID_ARGUMENT');
assert($complete->query('sample-owner.worker', $resolutionContext)->searches(['first'])->effectiveRange($completeFrom, $completeUntil)
    ->limit(100)->complete()->get()['error']['code'] === 'INVALID_ARGUMENT');
// Standard queries retain the legacy wire operations while normalizing their response.
$checks = [];
$availability = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$checks): bool {
    $checks[] = $body;
    return $body['method'] === 'hasProvider';
});
assert($availability->hasProvider('sample-owner.worker') && ! $availability->authorized('sample-owner.worker', $resolutionContext));
assert(array_column($checks, 'method') === ['hasProvider', 'authorized'] && ! isset($checks[0]['context'])
    && $checks[1]['context']['actor_public_id'] === $actor->publicId());
$queryWire = [];
$queryBatchWire = [];
$queryClient = new \Nexia\ResourceReference\TransportResourceReferences(
    static function (array $body) use (&$queryWire, $rangeReference): mixed {
        $queryWire[] = $body;
        return match ($body['method']) {
            'resolve' => $body['resource_id'] === 'missing' ? null : $rangeReference($body['resource_id'], $body['context']['as_of']),
            'resolveMany' => collect($body['resource_ids'])->filter(fn ($id) => $id !== 'missing')
                ->mapWithKeys(fn ($id) => [$id => $rangeReference($id, $body['context']['as_of'])])->all(),
            'resolveManyGrouped', 'resolveManyGroupedWithSchema' => collect($body['groups'])->map(fn ($group) => collect($group['resource_ids'])
                ->mapWithKeys(fn ($id) => [$id => $rangeReference($id, $group['as_of'])])->all())->all(),
            'search' => [$rangeReference('search-result', $body['context']['as_of'])],
            'searchPage', 'searchPageWithSchema', 'searchEffectiveRangePage' => ($body['page'] ?? 1) === 9 ? null :
                ['items' => [$rangeReference('page-result', $body['context']['as_of'])], 'current_page' => 1, 'last_page' => 1, 'per_page' => $body['per_page'], 'total' => 1],
            'searchEffectiveRange' => array_map($rangeReference, $body['queries']),
            default => throw new LogicException('Unexpected fixture operation.'),
        };
    },
    static function (array $bodies) use (&$queryBatchWire, $rangeReference): array {
        $queryBatchWire[] = $bodies;
        return [['status' => 200, 'result' => [$rangeReference('batch-result', $bodies[0]['context']['as_of'])]], ['status' => 403]];
    },
);
$keys = ['status', 'data', 'page', 'error'];
$beforeInvalidArguments = count($queryWire);
try {
    $queryClient->query('sample-owner.worker', $resolutionContext, ['id' => 'one']);
    throw new LogicException('Obsolete array query arguments were silently ignored.');
} catch (InvalidArgumentException) {}
try {
    $queryClient->queryBatch([], ['ignored']);
    throw new LogicException('Extra batch arguments were silently ignored.');
} catch (InvalidArgumentException) {}
assert(count($queryWire) === $beforeInvalidArguments);
$initialCount = count($queryWire);
$queryBase = $queryClient->query('sample-owner.worker', $resolutionContext);
$builderBatch = $queryClient->queryBatch([]);
$extraArgumentCalls = [
    fn () => $queryBase->where('id', '>', 1),
    fn () => $queryBase->whereIn('id', ['one'], 'unexpected'),
    fn () => $queryBase->search('one', 'unexpected'),
    fn () => $queryBase->searches(['one'], 'unexpected'),
    fn () => $queryBase->complete('unexpected'),
    fn () => $queryBase->limit(10, 'unexpected'),
    fn () => $queryBase->page(1, 10, 'unexpected'),
    fn () => $queryBase->effectiveRange($from, $until, 'unexpected'),
    fn () => $queryBase->asOf($from, 'unexpected'),
    fn () => $queryBase->effectiveThrough($until, 'unexpected'),
    fn () => $queryBase->orderBy('id', 'asc', 'unexpected'),
    fn () => $queryBase->useProviderFilters('unexpected'),
    fn () => $queryBase->get('unexpected'),
    fn () => $queryBase->snapshot($queryClient, 'unexpected'),
    fn () => $builderBatch->allowSharedFailure('unexpected'),
    fn () => $builderBatch->get('unexpected'),
    fn () => new \Nexia\ResourceReference\ResourceReferenceQuery($queryClient, 'sample-owner.worker', $resolutionContext, static fn () => [], 'unexpected'),
    fn () => new \Nexia\ResourceReference\ResourceReferenceQueryBatch($queryClient, [], static fn () => [], false, 'unexpected'),
];
foreach ($extraArgumentCalls as $attempt) {
    try {
        $attempt();
        throw new LogicException('Extra fluent arguments were silently ignored.');
    } catch (InvalidArgumentException) {}
}
assert(count($queryWire) === $initialCount);
$queryOne = $queryBase->where('id', 'one');
$queryTwo = $queryBase->where('id', 'two');
assert(count($queryWire) === $initialCount);
assert($queryOne->get()['data'][0]->resourceId === 'one' && $queryTwo->get()['data'][0]->resourceId === 'two');
assert($queryBase->where('id', 'one')->where('id', 'two')->get()['error']['code'] === 'INVALID_ARGUMENT');
assert($queryBase->whereIn('id', ['one'])->whereIn('id', ['two'])->get()['error']['code'] === 'INVALID_ARGUMENT');
assert($queryBase->search('one')->search('two')->get()['error']['code'] === 'INVALID_ARGUMENT');
assert($queryBase->search('')->page(1, 5)->page(2, 5)->get()['error']['code'] === 'INVALID_ARGUMENT');
assert($queryBase->page(1, 10)->get()['page']['perPage'] === 10 && end($queryWire)['query'] === '');
assert($queryBase->limit(10)->get()['status'] === 'success' && end($queryWire)['method'] === 'search'
    && end($queryWire)['limit'] === 10 && end($queryWire)['query'] === '');
class CandidateProviderFixture extends RestrictedResourceReferenceProvider
{
    protected function key(): string
    {
        return 'sample-owner.candidate';
    }

    public function restrictedReads(): array
    {
        return ['sample-consumer.assignment' => [
            'permission' => 'sample-consumer.assignment.read', 'population' => 'legal_entity',
            'filter' => 'candidate_id', 'fields' => ['name'],
        ]];
    }

    public function authorized(ResourceReferenceResolutionContext $context): bool
    {
        throw new LogicException('Legacy lookup must not enter the restricted provider.');
    }

    public function resolveCandidates(array $ids, ResourceReferenceResolutionContext $context): ResourceReferencePage
    {
        throw new LogicException('Legacy lookup must not enter the restricted provider.');
    }
}

$candidateProvider = new CandidateProviderFixture;
assert($candidateProvider->resourceKey() === 'sample-owner.candidate');
assert($candidateProvider->resolve('001', $resolutionContext) === null);
assert(! $candidateProvider instanceof ResourceReferenceSearchContribution);
assert(! $candidateProvider instanceof ResourceReferenceBatchResolutionContribution);
foreach ([
    new class extends CandidateProviderFixture implements ResourceReferenceSearchContribution {
        public function search(string $query, ResourceReferenceResolutionContext $context, int $limit): array { return []; }
    },
    new class extends CandidateProviderFixture implements ResourceReferenceBatchResolutionContribution {
        public function resolveMany(array $resourceIds, ResourceReferenceResolutionContext $context): array { return []; }
    },
] as $mixedProvider) {
    try {
        $mixedProvider->resourceKey();
        throw new RuntimeException('Mixed restricted and ordinary contributions were discoverable.');
    } catch (LogicException) {}
}

// Restricted providers use the existing schema page, even for one candidate.
$restrictedWire = [];
$restrictedPairs = 0;
$candidateReply = static function (array $body) use (&$restrictedWire): array {
    $restrictedWire[] = $body;
    $id = $body['context']['filters']['candidate_id'][0];
    $item = new ResolvedResourceReference('sample-owner', 'sample-owner.candidate', $id, $id,
        null, ['name' => 'Sample'], new DateTimeImmutable($body['context']['as_of']));

    return ['items' => [$item->snapshot()], 'current_page' => 1, 'last_page' => 1,
        'per_page' => $body['per_page'], 'total' => 1];
};
$restrictedClient = new readonly class(
    $candidateReply,
    static function (array $bodies) use ($candidateReply, &$restrictedPairs): array {
        ++$restrictedPairs;

        return array_map(static fn (array $body): array => ['status' => 200, 'result' => $candidateReply($body)], $bodies);
    },
) extends \Nexia\ResourceReference\TransportResourceReferences {
    protected function supportsSchemaPageBatch(): bool { return true; }
};
foreach ([null, $operatingUnit] as $unit) {
    $context = new ResourceReferenceResolutionContext($legalEntity, $actor, $resolutionContext->asOf,
        $unit === null ? 'sample-consumer.assignment' : 'sample-consumer.unit-assignment', $unit);
    $base = $restrictedClient->query('sample-owner.candidate', $context);
    foreach ([1, 49, 50, 51, 100, 101] as $count) {
        $restrictedWire = [];
        $ids = array_map(static fn (int $n): string => sprintf('%03d', $n), range(1, $count));
        if ($count > 50) {
            assert($base->whereIn('candidate_id', $ids)->page(1, $count)->get()['error']['code'] === 'INVALID_ARGUMENT');
            assert($restrictedWire === []);
        }
        $chunks = array_chunk($ids, 50);
        $queries = array_map(static fn ($chunk) => $base->whereIn('candidate_id', $chunk)->page(1, count($chunk)), $chunks);
        $single = array_map(static fn ($query) => $query->get(), $queries);
        $singleWire = $restrictedWire;
        $restrictedWire = [];
        $restrictedPairs = 0;
        $batch = $restrictedClient->queryBatch($queries)->get();
        assert($restrictedPairs === intdiv(count($chunks), 2));
        assert($batch['status'] === 'success' && $batch['data'] == $single);
        assert($restrictedWire === $singleWire && count($restrictedWire) === count($chunks));
        foreach ($chunks as $index => $chunk) {
            $candidatePage = \Nexia\ResourceReference\ReferenceQueryResult::page($single[$index]);
            assert($candidatePage->total === 1 && $candidatePage->items[0]->resourceId === $chunk[0]
                && $candidatePage->items[0]->fields === ['name' => 'Sample']);
            assert($restrictedWire[$index] === [
                'method' => 'searchPageWithSchema', 'resource_key' => 'sample-owner.candidate',
                'query' => '', 'page' => 1, 'per_page' => count($chunk), 'standard_query' => true,
                'context' => [
                    'actor_public_id' => $actor->publicId(), 'legal_entity_public_id' => $legalEntity->publicId(),
                    'operating_unit_public_id' => $unit?->publicId(), 'as_of' => $context->asOf->format(DATE_ATOM),
                    'purpose' => $context->purpose, 'filters' => ['candidate_id' => $chunk],
                    'sort' => null, 'effective_through' => null,
                ],
            ]);
        }
    }
}

$bounded = $queryBase->where('active', false)->whereIn('count', [0, 2])->orderBy('label')->limit(10);
$boundedResult = $bounded->get();
assert($boundedResult['page']['perPage'] === 10 && end($queryWire)['method'] === 'searchPageWithSchema'
    && end($queryWire)['context']['filters'] === ['active' => '0', 'count' => ['0', '2']]
    && end($queryWire)['context']['sort'] === 'label');
assert($queryClient->queryBatch([$bounded])->get()['data'][0] == $boundedResult);
assert($queryBase->whereIn('active', [true, false])->limit(100)->get()['page']['perPage'] === 100
    && end($queryWire)['context']['filters'] === ['active' => ['1', '0']]);
assert($queryBase->where('code', '001')->get()['status'] === 'success' && end($queryWire)['context']['filters']['code'] === '001');
foreach ([$queryBase->effectiveRange($from, $until)->page(1), $queryBase->page(1)->effectiveRange($from, $until)] as $rangePage) {
    assert($rangePage->get()['page']['perPage'] === 500);
}
assert($queryBase->effectiveRange($from, $until)->page(1, 25)->get()['page']['perPage'] === 25);
$pageCalls = [];
$pages = new readonly class(
    static function (array $body) use (&$pageCalls): ?array {
        $pageCalls[] = $body;
        return null;
    },
    static function (array $bodies) use (&$pageCalls): array {
        $pageCalls[] = $bodies;
        return [['status' => 200, 'result' => ['items' => [], 'current_page' => 1, 'last_page' => 1, 'per_page' => 50, 'total' => 0]],
            ['status' => 403]];
    },
) extends \Nexia\ResourceReference\TransportResourceReferences {
    protected function supportsSchemaPageBatch(): bool { return true; }
};
$basePage = $pages->query('sample-owner.worker', $resolutionContext);
$parts = array_map(fn ($ids) => $basePage->whereIn('code', $ids)->page(1, 50), array_chunk(range(1, 101), 50));
$combined = $pages->queryBatch($parts)->get();
assert(count($pageCalls) === 2 && array_column($pageCalls[0], 'method') === ['searchPageWithSchema', 'searchPageWithSchema']);
assert($pageCalls[0][1]['context']['filters']['code'] === array_map('strval', range(51, 100))
    && $pageCalls[1]['context']['filters']['code'] === ['101']);
assert($combined['status'] === 'partial' && $combined['data'][0]['page']['total'] === 0
    && $combined['data'][1]['error']['code'] === 'FORBIDDEN' && $combined['data'][2]['error']['code'] === 'PAGE_UNAVAILABLE');
assert($basePage->whereIn('code', range(1, 51))->page(1)->get()['error']['code'] === 'INVALID_ARGUMENT' && count($pageCalls) === 2);

$pageCalls = [];
$contextPage = new ResourceReferenceResolutionContext($legalEntity, $actor, $resolutionContext->asOf,
    $resolutionContext->purpose, $operatingUnit, filters: ['code' => 'first']);
$contextQuery = $pages->query('sample-owner.worker', $contextPage)->page(1, 50);
$implicitPage = $basePage->where('code', 'second')->limit(50);
$paired = $pages->queryBatch([$contextQuery, $implicitPage])->get();
assert(count($pageCalls) === 1 && array_column($pageCalls[0], 'method') === ['searchPageWithSchema', 'searchPageWithSchema']);
assert(array_column(array_column($pageCalls[0], 'context'), 'filters') === [['code' => 'first'], ['code' => 'second']]);
assert(array_column($pageCalls[0], 'per_page') === [50, 50] && $paired['status'] === 'partial'
    && $paired['data'][1]['error']['code'] === 'FORBIDDEN');
$pageCalls = [];
foreach ([$implicitPage->page(1), $contextQuery->limit(10), $basePage->orderBy('-label')->page(1)] as $invalidPage) {
    $badPages = $pages->queryBatch([$invalidPage, $invalidPage])->get();
    assert(array_column(array_column($badPages['data'], 'error'), 'code') === ['INVALID_ARGUMENT', 'INVALID_ARGUMENT']);
}
assert($pageCalls === []);
$pages->queryBatch([$contextQuery->useProviderFilters(), $implicitPage])->get();
assert(array_column($pageCalls, 'method') === ['searchPage', 'searchPageWithSchema']);

$pageCalls = [];
$otherScope = new ResourceReferenceResolutionContext($legalEntity, $actor, $resolutionContext->asOf, 'sample.other', $operatingUnit);
$otherPage = $pages->query('sample-owner.worker', $otherScope)->where('code', 'other')->page(1, 50);
$pages->queryBatch([$parts[0], $otherPage])->get();
assert(array_column($pageCalls, 'method') === ['searchPageWithSchema', 'searchPageWithSchema']);

$maxFilters = $queryBase;
for ($field = 1; $field <= 20; $field++) {
    $maxFilters = $maxFilters->where('field'.$field, 'value');
}
assert($maxFilters->get()['status'] === 'success' && count(end($queryWire)['context']['filters']) === 20);
$beforeInvalid = count($queryWire);
$beforeBatchInvalid = count($queryBatchWire);
foreach ([$queryBase->search(str_repeat('x', 161)), $queryBase->limit(0), $queryBase->limit(-1), $queryBase->limit(101), $queryBase->page(0),
    $queryBase->page(1, 0), $queryBase->page(100001), $queryBase->effectiveRange($from, $until)->page(1, 1001),
    $queryBase->effectiveRange($until, $from)->page(1),
    $queryBase->orderBy('-label', 'asc'), $maxFilters->where('extra', 'value'),
    $bounded->page(1), $queryBase->where('active', true)->limit(101), $queryBase->where('active', true)->limit(0),
    $queryBase->where('count', null), $queryBase->where('id', false), $queryBase->whereIn('id', [1, 2])] as $invalid) {
    $failure = $invalid->get();
    assert($failure['error']['code'] === 'INVALID_ARGUMENT');
    assert($queryClient->queryBatch([$invalid, $invalid])->allowSharedFailure()->get()['data'] === [$failure, $failure]);
}
assert(count($queryWire) === $beforeInvalid && count($queryBatchWire) === $beforeBatchInvalid);
assert($queryBase->limit(100)->get()['status'] === 'success');
assert($queryBase->effectiveRange($from, $until)->page(1, 1000)->get()['page']['perPage'] === 1000);
$filteredQuery = $queryBase->whereIn('state', ['active', 'planned'])->orderBy('label', 'desc')->get();
assert($filteredQuery['status'] === 'success' && end($queryWire)['method'] === 'searchPageWithSchema');
assert(end($queryWire)['context']['filters']['state'] === ['active', 'planned'] && end($queryWire)['context']['sort'] === '-label');
assert($queryBase->where('state', 'active')->get()['status'] === 'success'
    && end($queryWire)['method'] === 'searchPageWithSchema');
assert($queryBase->where('state', 'active')->useProviderFilters()->get()['status'] === 'success'
    && end($queryWire)['method'] === 'searchPageWithSchema');
$before = count($queryWire);
$strict = $queryBase->where('state', 'active')->useProviderFilters();
foreach ([$strict->where('id', 'one'), $strict->whereIn('id', ['one']),
    $strict->effectiveRange($from, $until)->page(1), $strict->effectiveRange($from, $until)->searches(['one'])] as $unsupportedQuery) {
    $failure = $unsupportedQuery->get();
    assert($failure['error']['code'] === 'UNSUPPORTED_IMPLEMENTATION');
    assert($queryClient->queryBatch([$unsupportedQuery, $unsupportedQuery])->allowSharedFailure()->get()['data'] === [$failure, $failure]);
}
assert(count($queryWire) === $before);
$strictContext = new ResourceReferenceResolutionContext($resolutionContext->legalEntity, $resolutionContext->actor,
    $resolutionContext->asOf, $resolutionContext->purpose, $resolutionContext->operatingUnit,
    effectiveThrough: $resolutionContext->asOf, filters: ['state' => 'active'], sort: '-label');
$strictId = $queryClient->query('sample-owner.worker', $strictContext)->where('id', 'one');
$before = count($queryWire);
assert($strictId->get()['status'] === 'success' && count($queryWire) - $before === 1
    && end($queryWire)['method'] === 'resolveManyGroupedWithSchema');
$unboundedStrict = new ResourceReferenceResolutionContext($resolutionContext->legalEntity, $resolutionContext->actor,
    $resolutionContext->asOf, $resolutionContext->purpose, $resolutionContext->operatingUnit,
    filters: ['state' => 'active'], sort: '-label');
$before = count($queryWire);
assert($queryClient->query('sample-owner.worker', $unboundedStrict)->where('id', 'one')->get()['error']['code'] === 'UNSUPPORTED_IMPLEMENTATION'
    && count($queryWire) === $before);
assert($strictId->useProviderFilters()->get()['status'] === 'success'
    && end($queryWire)['method'] === 'resolve' && end($queryWire)['context']['filters'] === ['state' => 'active']);
$strictPage = $queryClient->query('sample-owner.worker', $strictContext)->search('')->page(1, 5)->get();
assert($strictPage['status'] === 'success' && end($queryWire)['method'] === 'searchPageWithSchema');
$strictGroup = $queryClient->query('sample-owner.worker', $strictContext)->whereIn('id', ['one']);
$before = count($queryWire);
$grouped = $queryClient->queryBatch([$strictGroup, $strictGroup])->allowSharedFailure()->get();
assert($grouped['status'] === 'success' && count($queryWire) - $before === 1
    && end($queryWire)['method'] === 'resolveManyGroupedWithSchema');
$fluentGroup = $queryBase->whereIn('id', ['one'])->where('state', 'active')->orderBy('label', 'desc')
    ->effectiveThrough($resolutionContext->asOf);
$before = count($queryWire);
$grouped = $queryClient->queryBatch([$fluentGroup, $strictGroup])->allowSharedFailure()->get();
assert($grouped['status'] === 'success' && count($queryWire) - $before === 1
    && end($queryWire)['method'] === 'resolveManyGroupedWithSchema' && count(end($queryWire)['groups']) === 2);
$singleGrouped = $queryClient->queryBatch([$strictGroup])->allowSharedFailure()->get();
assert($singleGrouped['data'][0]['data'][0]->snapshot() === $strictGroup->get()['data'][0]->snapshot());
$before = count($queryWire);
$mixedModes = $queryClient->queryBatch([$strictGroup->useProviderFilters(), $strictGroup])->allowSharedFailure()->get();
assert($mixedModes['status'] === 'success' && count($queryWire) - $before === 2
    && array_column(array_slice($queryWire, -2), 'method') === ['resolveMany', 'resolveManyGroupedWithSchema']);
$individualWire = [];
$individualClient = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$individualWire): array {
    $individualWire[] = $body['method'];
    if ($body['method'] !== 'resolveMany') throw new \Symfony\Component\HttpKernel\Exception\HttpException(422);
    $owner = explode('.', $body['resource_key'], 2)[0];
    $id = $body['resource_ids'][0];
    $reference = new ResolvedResourceReference($owner, $body['resource_key'], $id, 'Synthetic', null, [],
        new DateTimeImmutable($body['context']['as_of']));
    return [$id => $reference->snapshot()];
});
$independent = $individualClient->queryBatch([
    $individualClient->query('sample-owner.worker', $resolutionContext)->whereIn('id', ['one'])->effectiveThrough($resolutionContext->asOf),
    $individualClient->query('other.item', $resolutionContext)->whereIn('id', ['two'])->effectiveThrough($resolutionContext->asOf),
])->allowSharedFailure()->get();
assert($independent['status'] === 'success' && $individualWire === ['resolveMany', 'resolveMany']);
$dated = $individualClient->query('sample-owner.worker', $resolutionContext)->effectiveThrough($resolutionContext->asOf);
$plainIds = $dated->whereIn('id', ['one']);
$filteredIds = $dated->where('state', 'active');
foreach ([true, false] as $plainFirst) {
    foreach ([[], ['two']] as $ids) {
        $individualWire = [];
        $queries = [$plainIds, $filteredIds->whereIn('id', $ids)];
        $mixed = $individualClient->queryBatch($plainFirst ? $queries : array_reverse($queries))->allowSharedFailure()->get();
        [$plainResult, $filteredResult] = $plainFirst ? $mixed['data'] : array_reverse($mixed['data']);
        assert($plainResult['status'] === 'success' && $plainResult['data'][0]->resourceId === 'one');
        if ($ids === []) {
            assert($mixed['status'] === 'success' && $filteredResult['data'] === [] && $individualWire === ['resolveMany']);
        } else {
            assert($mixed['status'] === 'partial' && $filteredResult['error']['code'] === 'INVALID_QUERY');
            assert($individualWire === ($plainFirst ? ['resolveMany', 'resolveManyGroupedWithSchema'] : ['resolveManyGroupedWithSchema', 'resolveMany']));
        }
    }
}
$individualWire = [];
$legacyIndependent = $individualClient->queryBatch([
    $individualClient->query('sample-owner.worker', $strictContext)->whereIn('id', ['one'])->useProviderFilters(),
    $individualClient->query('other.item', $strictContext)->whereIn('id', ['two'])->useProviderFilters(),
])->allowSharedFailure()->get();
assert($legacyIndependent['status'] === 'success' && $individualWire === ['resolveMany', 'resolveMany']);
$queryWire = [];
$one = $queryClient->query('sample-owner.worker', $resolutionContext)->where('id', 'one')->get();
$standardWire = $queryWire[0];
assert($standardWire['standard_query'] === true);
unset($standardWire['standard_query']);
assert(array_keys($one) === $keys && $one['status'] === 'success' && $one['data'][0]->snapshot() === $rangeReference('one', $resolutionContext->asOf->format(DATE_ATOM))
    && $one['page'] === null && $one['error'] === null && $standardWire['resource_id'] === 'one');
assert($queryClient->query('sample-owner.worker', $resolutionContext)->where('id', 'missing')->get()['data'] === []);
$assignmentCalls = 0;
$assignments = new \Nexia\ResourceReference\TransportResourceReferences(
    static function (array $body) use (&$assignmentCalls, $legalEntity): array {
        $assignmentCalls++;
        assert($body['standard_query'] === true && $body['resource_ids'] === ['a', 'missing', 'foreign', 'b']);
        assert($body['context']['legal_entity_public_id'] === $legalEntity->publicId());
        $records = [];
        foreach (['b', 'foreign', 'a'] as $id) {
            $records[$id] = (new ResolvedResourceReference('core', WorkforceAssignments::KEY, $id, 'Assignment', null,
                ['legal_entity_public_id' => $id === 'foreign' ? 'another-entity' : $legalEntity->publicId()],
                new DateTimeImmutable($body['context']['as_of'])))->snapshot();
        }
        return $records;
    },
);
$assignmentRows = WorkforceAssignments::resolve($assignments, $actor, $legalEntity, 'sample.assignment', array_map(
    static fn ($id) => ['id' => $id, 'from' => $from, 'through' => $until],
    ['first' => 'a', 2 => 'missing', 3 => 'foreign', 8 => 'b', 'again' => 'a'],
));
assert($assignmentCalls === 1 && array_keys($assignmentRows) === ['first', 8, 'again']);
assert(array_column($assignmentRows, 'resource_id') === ['a', 'b', 'a']);
$deniedAssignments = new \Nexia\ResourceReference\TransportResourceReferences(
    static fn () => throw new \Symfony\Component\HttpKernel\Exception\HttpException(403, 'private upstream details'),
);
try {
    WorkforceAssignments::resolve($deniedAssignments, $actor, $legalEntity, 'sample.assignment', [['id' => 'a', 'from' => $from]]);
    throw new RuntimeException('A failed assignment read cannot become an empty selection.');
} catch (\Nexia\ResourceReference\ReferenceQueryFailure $failure) {
    assert($failure->queryCode === 'FORBIDDEN' && $failure->httpStatus === 403);
}
$ids = array_map(fn ($i) => 'id-'.$i, range(1, 205));
$many = $queryClient->query('sample-owner.worker', $resolutionContext)->whereIn('id', [...$ids, 'missing', 'id-1'])->get();
assert(array_column($many['data'], 'resourceId') === $ids);
assert($queryClient->query('sample-owner.worker', $resolutionContext)->whereIn('id', [])->get()['data'] === []);
$list = $queryClient->query('sample-owner.worker', $resolutionContext)->search('example')->get();
assert($list['data'][0]->resourceId === 'search-result');
$page = $queryClient->query('sample-owner.worker', $resolutionContext)->search('example')->page(1)->get();
assert($page['data'][0]->resourceId === 'page-result'
    && $page['page'] === ['number' => 1, 'last' => 1, 'perPage' => 25, 'total' => 1, 'hasMore' => false]);
$range = $queryClient->query('sample-owner.worker', $resolutionContext)->searches(['one'])->effectiveRange($from, $until)->get();
assert($range['data'][0]->resourceId === 'one');
$normalizedWire = [];
$normalizedRange = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$normalizedWire): array {
    $normalizedWire[] = $body;
    return [];
});
$normalizedResult = $normalizedRange->query('sample-owner.worker', $resolutionContext)->searches(['', '  ', ' one ', 'one'])->effectiveRange($from, $until)->limit(50000)->get();
assert($normalizedResult['status'] === 'success' && $normalizedResult['data'] === []);
assert($normalizedWire[0]['queries'] === ['', '  ', ' one ', 'one'] && $normalizedWire[0]['limit'] === 50000);
$emptyResult = $normalizedRange->query('sample-owner.worker', $resolutionContext)->searches(['', '  '])->effectiveRange($from, $until)->get();
assert($emptyResult['status'] === 'success' && $emptyResult['data'] === [] && count($normalizedWire) === 2
    && $normalizedWire[1]['queries'] === ['', '  ']);
$tooLarge = $normalizedRange->query('sample-owner.worker', $resolutionContext)->searches(['one'])->effectiveRange($from, $until)->limit(100001)->get();
assert($tooLarge['error']['code'] === 'INVALID_ARGUMENT' && count($normalizedWire) === 2);
$rangePage = $queryClient->query('sample-owner.worker', $resolutionContext)->effectiveRange($from, $until)->get();
assert($rangePage['data'][0]->resourceId === 'page-result' && $rangePage['page']['perPage'] === 500);
// Migrating a range page must keep the old 500-row window on every request.
foreach ([0, 1, 499, 500, 501] as $rowCount) {
    $records = array_map(static fn ($id) => $rangeReference('worker-'.$id), array_keys(array_fill(0, $rowCount, true)));
    $window = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use ($records, $rowCount, $from, $until): array {
        assert($body['method'] === 'searchEffectiveRangePage' && $body['per_page'] === 500);
        assert($body['from'] === $from->format(DATE_ATOM) && $body['until'] === $until->format(DATE_ATOM));
        return ['items' => array_slice($records, ($body['page'] - 1) * 500, 500), 'current_page' => $body['page'],
            'last_page' => $rowCount > 500 ? 2 : 1, 'per_page' => 500, 'total' => $rowCount];
    });
    $selector = $window->query('sample-owner.worker', $resolutionContext)->effectiveRange($from, $until);
    $seen = [];
    for ($number = 1; $number <= ($rowCount > 500 ? 2 : 1); $number++) {
        $newPage = $selector->page($number, 500)->get();
        assert($newPage['status'] === 'success' && $newPage['page']['total'] === $rowCount
            && $newPage['page']['hasMore'] === ($number * 500 < $rowCount));
        assert(array_map(fn ($item) => $item->snapshot(), $newPage['data']) === array_slice($records, ($number - 1) * 500, 500));
        array_push($seen, ...array_column($newPage['data'], 'resourceId'));
    }
    assert(count($seen) === $rowCount && count(array_unique($seen)) === $rowCount);
}
// A final page may contain fewer visible rows, but never more than the remaining total.
$lastPage = ['items' => [$rangeReference('one'), $rangeReference('two')], 'current_page' => 2,
    'last_page' => 2, 'per_page' => 500, 'total' => 501];
$lastHost = new readonly class(static fn () => $lastPage, static fn () => [
    ['status' => 200, 'result' => $lastPage],
    ['status' => 200, 'result' => array_replace($lastPage, ['total' => 502])],
]) extends \Nexia\ResourceReference\TransportResourceReferences {
    protected function effectiveRangePageBatchLimit(): int { return 2; }
};
$lastQuery = $lastHost->query('sample-owner.worker', $resolutionContext)->effectiveRange($from, $until)->page(2, 500);
assert($lastQuery->get()['error']['code'] === 'QUERY_FAILED');
$lastPair = $lastHost->queryBatch([$lastQuery, $lastQuery])->allowSharedFailure()->get();
assert($lastPair['status'] === 'partial' && $lastPair['data'][0]['error']['code'] === 'QUERY_FAILED'
    && count($lastPair['data'][1]['data']) === 2);
assert(ResourceReferencePage::empty(2, 500)->items === []);
assert($queryClient->query('sample-owner.worker', $resolutionContext)->effectiveRange($from, $until)
    ->page(9, 500)->get()['error']['code'] === 'PAGE_UNAVAILABLE');
$unavailable = $queryClient->query('sample-owner.worker', $resolutionContext)->search('')->page(9)->get();
assert($unavailable === ['status' => 'error', 'data' => [], 'page' => null, 'error' => ['code' => 'PAGE_UNAVAILABLE', 'httpStatus' => null]]);
$bad = $queryClient->query('sample-owner.worker', $resolutionContext)->where('id', 'one')->search('conflicting')->get();
assert($bad['status'] === 'error' && $bad['error']['code'] === 'INVALID_ARGUMENT' && $bad['data'] === []);
$denied = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => throw new \Symfony\Component\HttpKernel\Exception\HttpException(403, 'private upstream details'));
$deniedResult = $denied->query('sample-owner.worker', $resolutionContext)->where('id', 'one')->get();
assert($deniedResult['error'] === ['code' => 'FORBIDDEN', 'httpStatus' => 403]
    && ! str_contains(json_encode($deniedResult, JSON_THROW_ON_ERROR), 'private upstream details'));
$batchContext = new ResourceReferenceResolutionContext($resolutionContext->legalEntity, $resolutionContext->actor,
    new DateTimeImmutable('2026-01-01'), $resolutionContext->purpose, $resolutionContext->operatingUnit,
    effectiveThrough: new DateTimeImmutable('2026-01-31'), filters: ['state' => ['active']]);
$batchContext2 = new ResourceReferenceResolutionContext($resolutionContext->legalEntity, $resolutionContext->actor,
    new DateTimeImmutable('2026-02-01'), $resolutionContext->purpose, $resolutionContext->operatingUnit,
    effectiveThrough: new DateTimeImmutable('2026-02-28'), filters: ['state' => ['planned']]);
$valid = $queryClient->query('sample-owner.worker', $resolutionContext)->where('id', 'one');
$otherOwner = $individualClient->query('sample-owner.worker', $resolutionContext)->where('id', 'other');
$raw = ['resource_key' => 'sample-owner.worker', 'context' => $resolutionContext, 'options' => ['id' => 'one']];
$before = [count($queryWire), count($individualWire), count($queryBatchWire)];
foreach ([$raw, $otherOwner, null] as $invalidRequest) {
    $rejected = $queryClient->queryBatch([$valid, $invalidRequest])->allowSharedFailure()->get();
    assert(($rejected['error']['code'] ?? null) === 'INVALID_BATCH' && $rejected['data'] === []);
}
assert($before === [count($queryWire), count($individualWire), count($queryBatchWire)]);
$batch = $queryClient->queryBatch([
    $queryClient->query('sample-owner.worker', $batchContext)->useProviderFilters()->whereIn('id', ['first']),
    $queryClient->query('sample-owner.worker', $batchContext2)->useProviderFilters()->whereIn('id', ['second']),
    $queryClient->query('sample-owner.worker', $batchContext)->useProviderFilters()->search('one'),
    $queryClient->query('sample-owner.worker', $batchContext2)->useProviderFilters()->search('two'),
    $queryClient->query('sample-owner.worker', $batchContext)->useProviderFilters()->where('id', 'last'),
    $queryClient->query('sample-owner.worker', $batchContext)->useProviderFilters()->where('id', 'x')->search('bad'),
])->allowSharedFailure()->get();
assert(array_keys($batch) === $keys && $batch['status'] === 'partial' && $batch['error'] === null && $batch['page'] === null);
assert(array_column($batch['data'], 'status') === ['success', 'success', 'success', 'error', 'success', 'error']);
foreach ($batch['data'] as $result) assert(array_keys($result) === $keys);
assert($batch['data'][0]['data'][0]->asOf == $batchContext->asOf && $batch['data'][1]['data'][0]->asOf == $batchContext2->asOf
    && $batch['data'][3]['error']['code'] === 'FORBIDDEN' && $batch['data'][3]['error']['httpStatus'] === 403
    && $batch['data'][4]['data'][0]->resourceId === 'last' && $batch['data'][5]['error']['code'] === 'INVALID_ARGUMENT');
assert(count($queryBatchWire) === 1 && count($queryBatchWire[0]) === 2);
// Legacy grouped requests default their end date to each group's as-of date.
$datedGroups = [];
$datedRequests = [];
for ($day = 1; $day <= 31; $day++) {
    $date = new DateTimeImmutable(sprintf('2026-01-%02d', $day));
    $group = ['resource_ids' => ['worker'], 'as_of' => $date];
    $datedGroups['day-'.$day] = $group;
    $context = new ResourceReferenceResolutionContext($resolutionContext->legalEntity, $resolutionContext->actor,
        $date, $resolutionContext->purpose, $resolutionContext->operatingUnit, effectiveThrough: $date);
    $datedRequests[] = $queryClient->query('sample-owner.worker', $context)->useProviderFilters()->whereIn('id', ['worker']);
}
$before = count($queryWire);
$standardDated = $queryClient->queryBatch($datedRequests)->allowSharedFailure()->get();
assert($standardDated['status'] === 'success' && count($queryWire) - $before === 1);
assert(count($standardDated['data']) === count($datedGroups));
foreach (array_values($datedGroups) as $index => $group) {
    assert($standardDated['data'][$index]['data'][0]->asOf == $group['as_of']);
}
$tooLargeResponse = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => throw new \Symfony\Component\HttpKernel\Exception\HttpException(413));
$tooLargeResult = $tooLargeResponse->query('sample-owner.worker', $resolutionContext)->searches(['one'])->effectiveRange($from, $until)->limit(50000)->get();
assert($tooLargeResult['status'] === 'error' && $tooLargeResult['error']['code'] === 'TOO_LARGE' && $tooLargeResult['data'] === []);
// Standard reads reject substituted identities and dates without exposing snapshots.
$at = $resolutionContext->asOf->format(DATE_ATOM);
foreach ([
    $rangeReference('other', $at),
    (new ResolvedResourceReference('other', 'other.worker', 'one', 'Synthetic', null, [], new DateTimeImmutable($at)))->snapshot(),
    $rangeReference('one', '2020-01-01'),
] as $invalidSnapshot) {
    $untrusted = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => $invalidSnapshot);
    $invalid = $untrusted->query('sample-owner.worker', $resolutionContext)->where('id', 'one')->get();
    assert($invalid['status'] === 'error' && $invalid['error']['code'] === 'QUERY_FAILED' && $invalid['data'] === []);
}
$extra = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => ['other' => $rangeReference('other', $at)]);
assert($extra->query('sample-owner.worker', $resolutionContext)->whereIn('id', ['one'])->get()['status'] === 'error');
$wrongSearch = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => [$rangeReference('one', '2020-01-01')]);
assert($wrongSearch->query('sample-owner.worker', $resolutionContext)->search('one')->get()['status'] === 'error');
$protectedCalls = [];
$protectedTransport = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$protectedCalls): mixed {
    $protectedCalls[] = $body['method'];
    $id = $body['resource_id'] ?? $body['resource_ids'][0];
    $reference = new ResolvedResourceReference('sample-owner', 'sample-owner.worker', $id, 'Synthetic', null, [],
        new DateTimeImmutable($body['context']['as_of']), protectedValues: ['synthetic' => 'private-fixture']);
    $snapshot = [...$reference->snapshot(), 'protected_values' => $reference->protectedValues()];
    return $body['method'] === 'resolve' ? $snapshot : [$id => $snapshot];
});
$protectedResult = $protectedTransport->query('sample-owner.worker', $boundedResolutionContext)->where('id', 'one')->useProviderFilters()->get();
assert($protectedResult['status'] === 'success' && $protectedResult['data'][0]->hasProtectedValues());
$protectedBatch = $protectedTransport->queryBatch([
    $protectedTransport->query('sample-owner.worker', $boundedResolutionContext)->useProviderFilters()->whereIn('id', ['one']),
    $protectedTransport->query('sample-owner.worker', $boundedResolutionContext)->useProviderFilters()->where('id', 'two'),
    $protectedTransport->query('sample-owner.worker', $boundedResolutionContext)->useProviderFilters()->search('x'),
])->get();
assert($protectedBatch['status'] === 'partial' && $protectedBatch['data'][0]['data'][0]->hasProtectedValues()
    && $protectedBatch['data'][1]['data'][0]->hasProtectedValues()
    && $protectedBatch['data'][2]['error']['code'] === 'PROTECTED_VALUES_UNAVAILABLE');
assert($protectedCalls === ['resolve', 'resolveMany', 'resolve']);
foreach ([['items' => []], ['items' => [], 'current_page' => 2, 'last_page' => 1, 'per_page' => 25, 'total' => 0], 'bad'] as $invalidPage) {
    $invalidTransport = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => $invalidPage);
    $invalid = $invalidTransport->query('sample-owner.worker', $resolutionContext)->search('')->page(1)->get();
    assert($invalid['status'] === 'error' && $invalid['error']['code'] === 'QUERY_FAILED' && $invalid['data'] === []);
}
$row = $rangeReference('same', $resolutionContext->asOf->format(DATE_ATOM));
$duplicates = new \Nexia\ResourceReference\TransportResourceReferences(
    static fn (array $body) => $body['method'] === 'search' ? [$row, $row] :
        ['items' => [$row, $row], 'current_page' => 1, 'last_page' => 1, 'per_page' => 2, 'total' => 2],
    static fn () => [['status' => 200, 'result' => [$row, $row]], ['status' => 200, 'result' => [$row]]],
);
$search = $duplicates->query('sample-owner.worker', $resolutionContext)->search('');
foreach ([$search, $search->page(1, 2), $search->where('active', true)->page(1, 2)] as $selector) {
    assert($selector->get()['error']['code'] === 'QUERY_FAILED');
}
$partial = $duplicates->queryBatch([$search, $search])->get();
assert($partial['status'] === 'partial' && $partial['data'][0]['error']['code'] === 'QUERY_FAILED'
    && $partial['data'][1]['data'][0]->resourceId === 'same');
$overLimit = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => [
    $row, $rangeReference('other', $resolutionContext->asOf->format(DATE_ATOM)),
]);
assert($overLimit->query('sample-owner.worker', $resolutionContext)->limit(1)->get()['error']['code'] === 'QUERY_FAILED');
$pairedIds = new readonly class(
    static fn () => throw new LogicException('Unexpected fallback'),
    static fn () => [
        ['status' => 200, 'result' => ['01' => $rangeReference('01', $resolutionContext->asOf->format(DATE_ATOM))]],
        ['status' => 200, 'result' => ['other' => $rangeReference('other', $resolutionContext->asOf->format(DATE_ATOM))]],
    ],
) extends \Nexia\ResourceReference\TransportResourceReferences {
    protected function supportsReferenceIdBatch(): bool { return true; }
};
$exact = $pairedIds->query('sample-owner.worker', $resolutionContext);
$pairResult = $pairedIds->queryBatch([$exact->whereIn('id', ['01']), $exact->whereIn('id', ['1'])])->get();
assert($pairResult['status'] === 'partial' && $pairResult['data'][0]['data'][0]->resourceId === '01'
    && $pairResult['data'][1]['error']['code'] === 'QUERY_FAILED');
$fractional = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => new ResolvedResourceReference(
    'sample-owner', 'sample-owner.worker', 'one', 'Worker', null, [], $resolutionContext->asOf->modify('+1 microsecond'),
));
assert($fractional->query('sample-owner.worker', $resolutionContext)->where('id', 'one')->get()['error']['code'] === 'QUERY_FAILED');
$unsafeFailure = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => throw new \Nexia\ResourceReference\ReferenceQueryFailure('private-upstream-detail', 999));
$unsafeResult = $unsafeFailure->query('sample-owner.worker', $resolutionContext)->where('id', 'one')->get();
assert($unsafeResult['error'] === ['code' => 'QUERY_FAILED', 'httpStatus' => null]);
assert(! str_contains(json_encode($unsafeResult, JSON_THROW_ON_ERROR), 'private-upstream-detail'));
$invalidGrouped = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => null);
$badGrouped = $invalidGrouped->queryBatch([
    $invalidGrouped->query('sample-owner.worker', $batchContext)->useProviderFilters()->whereIn('id', ['a']),
    $invalidGrouped->query('sample-owner.worker', $batchContext2)->useProviderFilters()->whereIn('id', ['b']),
])->allowSharedFailure()->get();
assert($badGrouped['status'] === 'error' && array_column($badGrouped['data'], 'status') === ['error', 'error']);
$invalidRange = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => ['unexpected-key' => $rangeReference('one')]);
assert($invalidRange->query('sample-owner.worker', $resolutionContext)->searches(['one'])->effectiveRange($from, $until)->get()['status'] === 'error');
$emptyBatch = $queryClient->queryBatch([])->get();
assert($emptyBatch === ['status' => 'success', 'data' => [], 'page' => null, 'error' => null]);
$badBatch = $queryClient->queryBatch([['resource_key' => 'sample-owner.worker']])->get();
assert($badBatch['status'] === 'error' && $badBatch['error']['code'] === 'INVALID_BATCH');
$allDenied = $denied->queryBatch([
    $denied->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->where('id', 'one'),
    $denied->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->where('id', 'two'),
])->get();
assert($allDenied['status'] === 'error' && $allDenied['error'] === null && count($allDenied['data']) === 2);
$failing = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use ($rangeReference): mixed {
    if ($body['method'] === 'resolveManyGrouped') throw new RuntimeException('private group failure');
    return $rangeReference($body['resource_id'], $body['context']['as_of']);
});
$partial = $failing->queryBatch([
    $failing->query('sample-owner.worker', $batchContext)->useProviderFilters()->whereIn('id', ['a']),
    $failing->query('sample-owner.worker', $batchContext2)->useProviderFilters()->whereIn('id', ['b']),
    $failing->query('sample-owner.worker', $batchContext)->useProviderFilters()->where('id', 'c'),
])->allowSharedFailure()->get();
assert($partial['status'] === 'partial' && array_column($partial['data'], 'status') === ['error', 'error', 'success']
    && $partial['data'][0]['error']['code'] === 'QUERY_FAILED' && ! str_contains(json_encode($partial, JSON_THROW_ON_ERROR), 'private group failure'));

// An unsupported optional batch override falls back to supported individual reads.
readonly class RestrictedBatchSearchFixture extends \Nexia\ResourceReference\TransportResourceReferences
{
    public function searchBatch(array $searches): array { return []; }
}
$restrictedBatchSearch = new RestrictedBatchSearchFixture(static function (array $body) use ($rangeReference): mixed {
    return $body['method'] === 'search'
        ? [$rangeReference($body['query'], $body['context']['as_of'])]
        : $rangeReference($body['resource_id'], $body['context']['as_of']);
});
$mixed = $restrictedBatchSearch->queryBatch([
    $restrictedBatchSearch->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->search('one'),
    $restrictedBatchSearch->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->search('two'),
    $restrictedBatchSearch->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->where('id', 'one'),
])->get();
assert($mixed['status'] === 'success' && array_column($mixed['data'], 'status') === ['success', 'success', 'success']);
assert($mixed['data'][0]['data'][0]->resourceId === 'one' && $mixed['data'][2]['data'][0]->resourceId === 'one');
$pageFallback = new RestrictedBatchSearchFixture(static fn (array $body) => [
    'items' => [], 'current_page' => $body['page'], 'last_page' => 1, 'per_page' => $body['per_page'], 'total' => 0,
]);
$pageBatch = $pageFallback->queryBatch([
    $pageFallback->query('sample-owner.worker', $resolutionContext)->search('one')->page(1, 10),
    $pageFallback->query('sample-owner.worker', $resolutionContext)->search('two')->page(1, 10),
])->get();
assert($pageBatch['status'] === 'success' && array_column($pageBatch['data'], 'status') === ['success', 'success']);

// A subclass's legacy override must never be bypassed by an inherited standard method.
readonly class RestrictedExactReferenceFixture extends \Nexia\ResourceReference\TransportResourceReferences
{
    public function resolve(string $resourceKey, string $resourceId, ResourceReferenceResolutionContext $context): ?ResolvedResourceReference
    {
        return null;
    }
}
readonly class RestrictedManyReferenceFixture extends \Nexia\ResourceReference\TransportResourceReferences
{
    public function resolveMany(string $resourceKey, array $resourceIds, ResourceReferenceResolutionContext $context): array
    {
        return [];
    }
}
$restrictedExactWire = 0;
$restrictedExact = new RestrictedExactReferenceFixture(static function () use (&$restrictedExactWire): array {
    $restrictedExactWire++;
    return [];
});
assert($restrictedExact->resolve('sample-owner.worker', 'one', $strictContext) === null);
$restrictedExactQuery = $restrictedExact->query('sample-owner.worker', $strictContext)->where('id', 'one');
assert($restrictedExactQuery->get()['error']['code'] === 'UNSUPPORTED_IMPLEMENTATION' && $restrictedExactWire === 0);
assert($restrictedExact->queryBatch([$restrictedExactQuery])->allowSharedFailure()->get()['data'][0]['error']['code'] === 'UNSUPPORTED_IMPLEMENTATION'
    && $restrictedExactWire === 0);
$restrictedManyWire = 0;
$restrictedMany = new RestrictedManyReferenceFixture(static function () use (&$restrictedManyWire): array {
    $restrictedManyWire++;
    return [];
});
assert($restrictedMany->resolveMany('sample-owner.worker', ['one'], $strictContext) === []);
$restrictedManyQuery = $restrictedMany->query('sample-owner.worker', $strictContext)->whereIn('id', ['one']);
assert($restrictedManyQuery->get()['error']['code'] === 'UNSUPPORTED_IMPLEMENTATION' && $restrictedManyWire === 0);
assert($restrictedMany->queryBatch([$restrictedManyQuery])->allowSharedFailure()->get()['data'][0]['error']['code'] === 'UNSUPPORTED_IMPLEMENTATION'
    && $restrictedManyWire === 0);
readonly class RestrictedReferenceQueryFixture extends \Nexia\ResourceReference\TransportResourceReferences
{
    public function search(string $resourceKey, string $query, ResourceReferenceResolutionContext $context, int $limit = 25): array
    {
        return [];
    }
}
$restrictedCalls = 0;
$restricted = new RestrictedReferenceQueryFixture(static function () use (&$restrictedCalls, $resolved): array {
    $restrictedCalls++;
    return [$resolved->snapshot()];
});
assert($restricted->search('sample-owner.worker', '', $resolutionContext) === []);
assert($restricted->query('sample-owner.worker', $resolutionContext)->search('')->get()['error']['code'] === 'UNSUPPORTED_IMPLEMENTATION');
$restrictedBatch = $restricted->queryBatch([
    $restricted->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->search('first'),
    $restricted->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->search('second'),
])->get();
assert(array_column($restrictedBatch['data'], 'status') === ['error', 'error'] && $restrictedCalls === 0);
foreach ([fn () => $queryBase->page('0'), fn () => $queryBase->page(1, '1001'), fn () => $queryBase->limit('0')] as $invalidType) {
    try {
        $invalidType();
        assert(false);
    } catch (TypeError) {
    }
}
assert(! is_callable([$queryBase, 'options']) && ! method_exists($queryBase, 'allowLegacyContextFilters'));
foreach ([
    $queryBase->whereIn('id', [42]), $queryBase->whereIn('id', ['']),
    $queryBase->search('')->page(1)->limit(1),
    $queryBase->searches([42])->effectiveRange($from, $until),
    $queryBase->searches(['one'])->effectiveRange($until, $from),
] as $invalidQuery) {
    $invalid = $invalidQuery->get();
    assert($invalid['status'] === 'error' && $invalid['error']['code'] === 'INVALID_ARGUMENT');
}
$boundaryWire = [];
$boundary = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$boundaryWire) {
    $boundaryWire[] = $body;
    return $body['method'] === 'resolveMany' ? [] : null;
});
foreach (['', str_repeat('x', 256)] as $id) {
    assert($boundary->query('sample-owner.worker', $resolutionContext)->where('id', $id)->get()['error']['code'] === 'INVALID_ARGUMENT');
    assert($boundaryWire === []);
}
$lastInvalid = [...array_fill(0, 99, 'valid'), str_repeat('x', 256)];
assert($boundary->query('sample-owner.worker', $resolutionContext)->whereIn('id', $lastInvalid)->get()['error']['code'] === 'INVALID_ARGUMENT');
assert($boundaryWire === []);
try {
    new ResourceReferenceResolutionContext(null, $actor, $from, 'sample.filter', filters: ['key' => [...array_fill(0, 49, 'ok'), 42]]);
    assert(false, 'The final filter value must also be a string.');
} catch (InvalidArgumentException) {
}
foreach ([' id ', '   ', str_repeat('x', 255)] as $id) {
    assert($boundary->query('sample-owner.worker', $resolutionContext)->where('id', $id)->get()['status'] === 'success');
    assert(array_pop($boundaryWire)['resource_id'] === $id);
}
assert($boundary->query('sample-owner.worker', $resolutionContext)->whereIn('id', ['a' => ' id ', 'b' => '   '])->get()['status'] === 'success');
assert(array_pop($boundaryWire)['resource_ids'] === [' id ', '   ']);
foreach ([['status' => 200, 'result' => false], ['status' => 504, 'code' => 'RUNTIME_REFERENCE_DEADLINE_EXCEEDED']] as $bad) {
    $client = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => [], static fn () => [['status' => 200, 'result' => []], $bad]);
    $selector = $client->query('sample-owner.worker', $resolutionContext)->useProviderFilters();
    $items = $client->queryBatch([$selector->search('one'), $selector->search('two')])->get()['data'];
    assert($items[0]['status'] === 'success' && $items[1]['error']['code'] === ($bad['code'] ?? 'QUERY_FAILED'));
}
$contradictory = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => [], static fn () => [
    ['status' => 504, 'code' => 'RUNTIME_REFERENCE_DEADLINE_EXCEEDED', 'upstream_status' => 403],
    ['status' => 200, 'result' => []],
]);
$search = $contradictory->query('sample-owner.worker', $resolutionContext);
$pair = $contradictory->queryBatch([$search->search('one'), $search->search('two')])->get();
assert($pair['status'] === 'partial' && $pair['data'][0]['error'] === ['code' => 'TIMEOUT', 'httpStatus' => 504]);
$callback401 = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => throw new \Symfony\Component\HttpKernel\Exception\HttpException(401));
assert($callback401->query('sample-owner.worker', $resolutionContext)->where('id', 'one')->get()['error']
    === ['code' => 'UPSTREAM_AUTHENTICATION_FAILED', 'httpStatus' => 502]);
$callback401Batch = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => [], static fn () => [['status' => 401], ['status' => 200, 'result' => []]]);
$callback401Results = $callback401Batch->queryBatch([
    $callback401Batch->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->search('one'),
    $callback401Batch->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->search('two'),
])->get();
assert($callback401Results['data'][0]['error'] === ['code' => 'UPSTREAM_AUTHENTICATION_FAILED', 'httpStatus' => 502]);
$translator = new \Illuminate\Translation\Translator(new \Illuminate\Translation\ArrayLoader, 'en');
$validator = new \Illuminate\Validation\Validator($translator, [], []);
$frameworkFailures = [
    [(new \Illuminate\Auth\Access\AuthorizationException('private-fixture'))->withStatus(401), ['code' => 'UNAUTHENTICATED', 'httpStatus' => 401]],
    [(new \Illuminate\Auth\Access\AuthorizationException('private-fixture'))->withStatus(429), ['code' => 'RATE_LIMITED', 'httpStatus' => 429]],
    [new RuntimeException('private-fixture'), ['code' => 'QUERY_FAILED', 'httpStatus' => null]],
    [new class extends RuntimeException {
        public string $failureCode = 'private-fixture';
        public int $upstreamStatus = 600;
    }, ['code' => 'QUERY_FAILED', 'httpStatus' => null]],
    [new \Illuminate\Validation\ValidationException($validator), ['code' => 'INVALID_QUERY', 'httpStatus' => 422]],
    [new \Illuminate\Auth\Access\AuthorizationException('private-fixture'), ['code' => 'FORBIDDEN', 'httpStatus' => 403]],
    [(new \Illuminate\Auth\Access\AuthorizationException('private-fixture'))->asNotFound(), ['code' => 'NOT_FOUND', 'httpStatus' => 404]],
    [(new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel('PrivateFixture', ['private-fixture']), ['code' => 'NOT_FOUND', 'httpStatus' => 404]],
    [new \Illuminate\Auth\AuthenticationException('private-fixture'), ['code' => 'UNAUTHENTICATED', 'httpStatus' => 401]],
];
foreach ([403 => ['FORBIDDEN', 403], 401 => ['UPSTREAM_AUTHENTICATION_FAILED', 502],
    504 => ['TIMEOUT', 504], 413 => ['TOO_LARGE', 413]] as $upstream => [$code, $status]) {
    $error = new class($upstream) extends RuntimeException {
        public string $failureCode = 'RUNTIME_RESOURCE_READ_REJECTED';

        public function __construct(public readonly int $upstreamStatus)
        {
            parent::__construct('private-fixture');
        }
    };
    $frameworkFailures[] = [$error, ['code' => $code, 'httpStatus' => $status]];
}
foreach ($frameworkFailures as [$frameworkError, $expectedFailure]) {
    $frameworkClient = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => throw $frameworkError);
    $failure = $frameworkClient->query('sample-owner.worker', $resolutionContext)->where('id', 'one')->get();
    assert($failure['status'] === 'error' && $failure['error'] === $expectedFailure
        && ! str_contains(json_encode($failure, JSON_THROW_ON_ERROR), 'private-fixture'));
}
foreach (['RUNTIME_RESOURCE_READ_NOT_GRANTED' => 503, 'RUNTIME_REFERENCE_DEADLINE_EXCEEDED' => 504,
    'RUNTIME_REFERENCE_CYCLE' => 508, 'RUNTIME_REFERENCE_DEPTH_EXCEEDED' => 508] as $failureCode => $status) {
    $runtimeError = new class($failureCode) extends RuntimeException {
        public readonly ?int $upstreamStatus;
        public function __construct(public readonly string $failureCode) { $this->upstreamStatus = null; }
    };
    $failed = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => throw $runtimeError);
    assert($failed->query('sample-owner.worker', $resolutionContext)->where('id', 'one')->get()['error']
        === ['code' => $failureCode, 'httpStatus' => $status]);
}
$normalizedQueries = null;
$normalized = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$normalizedQueries): array {
    $normalizedQueries = $body['queries'];
    return [];
});
$normalized->query('sample-owner.worker', $resolutionContext)->searches([' one ', 'one', ' two '])->effectiveRange($from, $until)->get();
assert($normalizedQueries === [' one ', 'one', ' two ']);
$duplicateRange = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => [
    $rangeReference('same-worker', '2026-01-01'), $rangeReference('same-worker', '2026-06-01'),
]);
assert(count($duplicateRange->query('sample-owner.worker', $resolutionContext)->searches(['one'])->effectiveRange($from, $until)->get()['data']) === 2);
$sameInstant = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => [
    $rangeReference('same-worker', '2026-01-01'), $rangeReference('same-worker', '2026-01-01'),
]);
assert(count($sameInstant->query('sample-owner.worker', $resolutionContext)->searches(['one'])->effectiveRange($from, $until)->get()['data']) === 1);
$brokenInstant = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => [
    $rangeReference('same-worker', '2026-01-01'), ['invalid' => true],
]);
assert($brokenInstant->query('sample-owner.worker', $resolutionContext)->searches(['one'])->effectiveRange($from, $until)->get()['error']['code'] === 'QUERY_FAILED');
$rangeChunkCalls = [];
$chunkedRange = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$rangeChunkCalls, $rangeReference): array {
    $rangeChunkCalls[] = count($body['queries']);
    return [$rangeReference('same-worker', $body['queries'][0] === 'worker-1' ? '2026-01-01' : '2026-06-01')];
});
$chunkedResult = $chunkedRange->query('sample-owner.worker', $resolutionContext)->searches($rangeQueries)->effectiveRange($from, $until)->get();
assert($rangeChunkCalls === [100, 100, 1] && $chunkedResult['status'] === 'success' && count($chunkedResult['data']) === 2);
$rangeChunkCalls = [];
assert($chunkedRange->query('sample-owner.worker', $resolutionContext)->searches([])->effectiveRange($from, $until)->get()['data'] === [] && $rangeChunkCalls === []);
$nullBatchCalls = [];
$nullBatchClient = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$nullBatchCalls, $rangeReference): array {
    $nullBatchCalls[] = $body;
    assert($body['context']['effective_through'] === null);
    return collect($body['resource_ids'])->mapWithKeys(fn ($id) => [$id => $rangeReference($id, $body['context']['as_of'])])->all();
});
$nullBatchResult = $nullBatchClient->queryBatch([
    $nullBatchClient->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->whereIn('id', ['first', 'shared']),
    $nullBatchClient->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->whereIn('id', ['first', 'shared']),
])->get();
assert(count($nullBatchCalls) === 1 && $nullBatchCalls[0]['resource_ids'] === ['first', 'shared']);
assert(array_map(fn ($r) => $r->resourceId, $nullBatchResult['data'][0]['data']) === ['first', 'shared']);
assert(array_map(fn ($r) => $r->resourceId, $nullBatchResult['data'][1]['data']) === ['first', 'shared']);
$nullBatchCalls = [];
$differentOrder = $nullBatchClient->queryBatch([
    $nullBatchClient->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->whereIn('id', ['first', 'shared']),
    $nullBatchClient->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->whereIn('id', ['shared', 'first']),
])->get();
assert(count($nullBatchCalls) === 2
    && array_map(fn ($r) => $r->resourceId, $differentOrder['data'][0]['data']) === ['first', 'shared']
    && array_map(fn ($r) => $r->resourceId, $differentOrder['data'][1]['data']) === ['shared', 'first']);
$nullBatchCalls = [];
$differentDate = new ResourceReferenceResolutionContext($resolutionContext->legalEntity, $resolutionContext->actor,
    $resolutionContext->asOf->modify('+1 day'), $resolutionContext->purpose, $resolutionContext->operatingUnit);
$differentFilters = new ResourceReferenceResolutionContext($resolutionContext->legalEntity, $resolutionContext->actor,
    $resolutionContext->asOf, $resolutionContext->purpose, $resolutionContext->operatingUnit, filters: ['status' => 'active']);
$pairBodies = [];
$pairClient = new \Nexia\ResourceReference\TransportResourceReferences(
    static fn () => [],
    static function (array $bodies) use (&$pairBodies): array {
        $pairBodies[] = $bodies;
        return [['status' => 200, 'result' => []], ['status' => 403]];
    },
);
$plain = $pairClient->query('sample-owner.worker', $resolutionContext)->search('');
$filtered = $pairClient->query('sample-owner.worker', $differentFilters)->search('');
$mixedResult = $pairClient->queryBatch([$plain, $filtered->useProviderFilters()])->get();
assert($mixedResult['status'] === 'partial' && $mixedResult['data'][1]['error']['httpStatus'] === 403);
assert(array_column(array_column($pairBodies[0], 'context'), 'filters') === [[], ['status' => 'active']]);
$pairClient->queryBatch([$plain, $filtered])->get();
$pairClient->queryBatch([$plain, $filtered->where('state', 'open')])->get();
assert(count($pairBodies) === 1);
$nullBatchClient->queryBatch([
    $nullBatchClient->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->whereIn('id', ['first']),
    $nullBatchClient->query('sample-owner.worker', $differentDate)->useProviderFilters()->whereIn('id', ['second']),
    $nullBatchClient->query('sample-owner.worker', $differentFilters)->useProviderFilters()->whereIn('id', ['third']),
])->get();
assert(count($nullBatchCalls) === 3);
$sameDateCalls = [];
$sameDateClient = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$sameDateCalls, $rangeReference): array {
    $sameDateCalls[] = $body;
    return collect($body['resource_ids'])->mapWithKeys(fn ($id) => [$id => $rangeReference($id, $body['context']['as_of'])])->all();
});
$sameDateResult = $sameDateClient->queryBatch([
    $sameDateClient->query('sample-owner.worker', $batchContext)->useProviderFilters()->whereIn('id', ['first']),
    $sameDateClient->query('sample-owner.worker', $batchContext)->useProviderFilters()->whereIn('id', ['first']),
])->get();
assert(count($sameDateCalls) === 1 && $sameDateCalls[0]['method'] === 'resolveMany'
    && $sameDateCalls[0]['context']['effective_through'] === $batchContext->effectiveThrough->format(DATE_ATOM)
    && $sameDateResult['data'][0]['data'][0]->resourceId === 'first'
    && $sameDateResult['data'][1]['data'][0]->resourceId === 'first');
$groupMethods = [];
$groupedClient = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$groupMethods): array {
    $groupMethods[] = $body['method'];
    return [];
});
$groupQueries = [];
foreach (range(0, 30) as $offset) {
    $date = (new DateTimeImmutable('2026-01-01'))->modify('+'.$offset.' days');
    $selected = new ResourceReferenceResolutionContext($resolutionContext->legalEntity, $resolutionContext->actor,
        $date, $resolutionContext->purpose, $resolutionContext->operatingUnit, effectiveThrough: $date);
    $groupQueries[] = $groupedClient->query('sample-owner.worker', $selected)->useProviderFilters()->whereIn('id', ['same']);
}
assert($groupedClient->queryBatch($groupQueries)->allowSharedFailure()->get()['status'] === 'success' && $groupMethods === ['resolveManyGrouped']);
readonly class RestrictedGroupedReferenceQueryFixture extends \Nexia\ResourceReference\TransportResourceReferences
{
    public function resolveManyGrouped(string $resourceKey, array $groups, ResourceReferenceResolutionContext $context): array
    {
        return [];
    }
}
$restrictedGroupCalls = 0;
$restrictedGroup = new RestrictedGroupedReferenceQueryFixture(static function () use (&$restrictedGroupCalls): array {
    $restrictedGroupCalls++;
    return [];
});
$blockedGroupBatch = $restrictedGroup->queryBatch([
    $restrictedGroup->query('sample-owner.worker', $batchContext)->useProviderFilters()->whereIn('id', ['one']),
    $restrictedGroup->query('sample-owner.worker', $batchContext2)->useProviderFilters()->whereIn('id', ['two']),
])->allowSharedFailure()->get();
assert($blockedGroupBatch['status'] === 'success' && $blockedGroupBatch['error'] === null
    && array_column($blockedGroupBatch['data'], 'status') === ['success', 'success'] && $restrictedGroupCalls === 2);
$singleGroupBatch = $restrictedGroup->queryBatch([$restrictedGroup->query('sample-owner.worker', $batchContext)->useProviderFilters()->whereIn('id', ['one'])])->get();
assert($singleGroupBatch['status'] === 'success' && $singleGroupBatch['data'][0]['data'] === [] && $restrictedGroupCalls === 3);
$mixedBatch = $queryClient->queryBatch([
    $queryClient->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->searches(['one'])->effectiveRange($from, $until),
    $queryClient->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->effectiveRange($from, $until)->page(1, 500),
    $queryClient->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->search('sample')->page(1),
    $queryClient->query('sample-owner.worker', $resolutionContext)->useProviderFilters()->where('id', 'one'),
])->get();
assert($mixedBatch['status'] === 'success' && count($mixedBatch['data']) === 4
    && $mixedBatch['data'][0]['data'][0]->resourceId === 'one'
    && $mixedBatch['data'][1]['page']['number'] === 1 && $mixedBatch['data'][2]['page']['number'] === 1
    && $mixedBatch['data'][3]['data'][0]->resourceId === 'one');

// Exact reads preserve protected values without leaking them into snapshots.
$protectedWire = [];
$protectedAt = $boundedResolutionContext->asOf;
$protectedReference = new ResolvedResourceReference('sample-owner', 'sample-owner.worker', 'worker', 'Synthetic', null, [], $protectedAt,
    protectedValues: ['synthetic' => 'private-fixture']);
$protectedSnapshot = [...$protectedReference->snapshot(), 'protected_values' => $protectedReference->protectedValues()];
$protectedClient = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$protectedWire, $protectedSnapshot): mixed {
    $protectedWire[] = $body;
    return $body['method'] === 'resolve' ? $protectedSnapshot : ['worker' => $protectedSnapshot];
});
$oneProtected = $protectedClient->query('sample-owner.worker', $boundedResolutionContext)->where('id', 'worker')->useProviderFilters()->get();
$manyProtected = $protectedClient->query('sample-owner.worker', $boundedResolutionContext)->whereIn('id', ['worker'])->useProviderFilters()->get();
assert($oneProtected['data'][0]->hasProtectedValues() && $manyProtected['data'][0]->hasProtectedValues());
assert($oneProtected['data'][0]->protectedValues() === $manyProtected['data'][0]->protectedValues());
assert($oneProtected['data'][0]->protectedValues() === $protectedReference->protectedValues());
assert(($protectedWire[0]['context']['include_protected_values'] ?? null) === true && count($protectedWire) === 2);
assert(! str_contains(json_encode($oneProtected['data'][0]->snapshot(), JSON_THROW_ON_ERROR), 'private-fixture'));
$unexpectedProtected = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => $protectedSnapshot);
foreach (['invalid', [...$protectedSnapshot, 'protected_values' => null], [...$protectedSnapshot, 'protectedValues' => []]] as $invalidProtected) {
    $invalidClient = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => $invalidProtected);
    assert($invalidClient->query('sample-owner.worker', $boundedResolutionContext)->where('id', 'worker')->useProviderFilters()->get()['status'] === 'error');
}
$extraClient = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => ['other' => $protectedSnapshot]);
assert($extraClient->query('sample-owner.worker', $boundedResolutionContext)->whereIn('id', ['worker'])->useProviderFilters()->get()['status'] === 'error');
$wrongClient = new \Nexia\ResourceReference\TransportResourceReferences(static fn () => $protectedSnapshot);
assert($wrongClient->query('sample-owner.worker', $boundedResolutionContext)->where('id', 'other')->useProviderFilters()->get()['status'] === 'error');
$legacyAttempts = 0;
$legacyHost = new \Nexia\ResourceReference\TransportResourceReferences(static function () use (&$legacyAttempts): never {
    $legacyAttempts++;
    throw new \Symfony\Component\HttpKernel\Exception\HttpException(422);
});
$result = $legacyHost->query('sample-owner.worker', $boundedResolutionContext)->where('id', 'worker')->useProviderFilters()->get();
assert($result['error']['code'] === 'INVALID_QUERY' && $legacyAttempts === 1);
echo "Protected standard reads passed.\n";

// Five independent contexts use two bounded exchanges and one ordinary read, in order.
$rangeGroups = [];
$rangePage = ['items' => [], 'current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 0];
$singleRange = static function (array $body) use (&$rangeGroups, $rangePage): array {
    $rangeGroups[] = [$body['context']['as_of']];
    return $rangePage;
};
$batchRange = static function (array $bodies) use (&$rangeGroups, $rangePage): array {
    assert(array_column($bodies, 'method') === ['searchEffectiveRangePage', 'searchEffectiveRangePage']);
    assert(array_column($bodies, 'standard_query') === [true, true]);
    $rangeGroups[] = array_column(array_column($bodies, 'context'), 'as_of');
    return [['status' => 200, 'result' => $rangePage], ['status' => 200, 'result' => null]];
};
$rangeHost = new readonly class($singleRange, $batchRange) extends \Nexia\ResourceReference\TransportResourceReferences {
    protected function effectiveRangePageBatchLimit(): int { return 2; }
};
$contexts = [];
for ($day = 1; $day <= 5; $day++) {
    $contexts[] = new ResourceReferenceResolutionContext($legalEntity, $actor, new DateTimeImmutable("2026-01-0{$day}"), 'sample-owner.read');
}
$readRangePages = static function ($host, array $contexts, bool $share = true): array {
    $queries = array_map(fn ($context) => $host->query('sample-owner.worker', $context)
        ->effectiveRange($contexts[0]->asOf, $contexts[4]->asOf)->page(1, 100), $contexts);
    $batch = $host->queryBatch($queries);
    return ($share ? $batch->allowSharedFailure() : $batch)->get()['data'];
};
$pages = $readRangePages($rangeHost, $contexts);
assert(array_map('count', $rangeGroups) === [2, 2, 1]);
assert(array_merge(...$rangeGroups) === array_map(fn ($c) => $c->asOf->format(DATE_ATOM), $contexts));
assert(array_map(fn ($p) => $p['page']['total'] ?? null, $pages) === [0, null, 0, null, 0]);
$rangeGroups = [];
// The callback authenticates one actor. Keep separate purposes out of its shared failure scope.
$otherActor = clone $actor;
$otherActor->id = 'other-actor';
$otherEntity = clone $legalEntity;
$otherEntity->id = 'other-entity';
$mixedScopes = [
    $contexts[0],
    new ResourceReferenceResolutionContext($legalEntity, $otherActor, $contexts[1]->asOf, 'sample-owner.read'),
    new ResourceReferenceResolutionContext($legalEntity, $otherActor, $contexts[2]->asOf, 'sample-owner.export'),
    $contexts[3],
    new ResourceReferenceResolutionContext($otherEntity, $actor, $contexts[4]->asOf, 'sample-owner.read'),
];
$readRangePages($rangeHost, $mixedScopes);
assert(array_map('count', $rangeGroups) === [1, 1, 1, 2]);
$rangeGroups = [];

// A host may return individual errors even when a shared transport failure is allowed.
$rangeReplies = new readonly class($singleRange, static fn () => [
    ['status' => 200, 'result' => $rangePage],
    ['status' => 403],
    ['status' => 504, 'code' => 'RUNTIME_REFERENCE_DEADLINE_EXCEEDED'],
    ['status' => 200],
    ['status' => 200, 'result' => null],
]) extends \Nexia\ResourceReference\TransportResourceReferences {
    protected function effectiveRangePageBatchLimit(): int { return 6; }
};
$pages = $readRangePages($rangeReplies, $contexts);
assert($pages[0]['status'] === 'success');
assert($pages[1]['error'] === ['code' => 'FORBIDDEN', 'httpStatus' => 403]);
assert($pages[2]['error'] === ['code' => 'RUNTIME_REFERENCE_DEADLINE_EXCEEDED', 'httpStatus' => 504]);
assert($pages[3]['error']['code'] === 'QUERY_FAILED' && $pages[4]['error']['code'] === 'PAGE_UNAVAILABLE');

$brokenRange = new readonly class($singleRange, static fn () => []) extends \Nexia\ResourceReference\TransportResourceReferences {
    protected function effectiveRangePageBatchLimit(): int { return 6; }
};
assert(array_column(array_column($readRangePages($brokenRange, $contexts), 'error'), 'code') === array_fill(0, 5, 'QUERY_FAILED'));

$legacyRange = new \Nexia\ResourceReference\TransportResourceReferences($singleRange, static fn () => throw new LogicException('Unexpected batch'));
assert(count($readRangePages($legacyRange, $contexts)) === 5);
assert(array_map('count', $rangeGroups) === [1, 1, 1, 1, 1]);
echo "Effective-range page batch and legacy reads passed.\n";

$widths = [];
$wideHost = new readonly class($singleRange, static function (array $bodies) use (&$widths): array {
    $widths[] = count($bodies);
    return array_fill(0, count($bodies), ['status' => 200, 'result' => null]);
}) extends \Nexia\ResourceReference\TransportResourceReferences {
    protected function effectiveRangePageBatchLimit(): int { return 6; }
};
$many = array_fill(0, 14, $contexts[0]);
assert(array_column(array_column($readRangePages($wideHost, $many), 'error'), 'code') === array_fill(0, 14, 'PAGE_UNAVAILABLE'));
assert($widths === [6, 6, 2]);
$rangeGroups = [];
$readRangePages($wideHost, $contexts, false);
assert(array_map('count', $rangeGroups) === [1, 1, 1, 1, 1]);

// Equal instants can select different business dates in the owner's timezone.
$utc = new DateTimeImmutable('2026-01-01T16:00:00Z');
$seoul = $utc->setTimezone(new DateTimeZone('Asia/Seoul'));
$dateReads = [];
$dateClient = new \Nexia\ResourceReference\TransportResourceReferences(static function (array $body) use (&$dateReads): array {
    $dateReads[] = [$body['context']['as_of'], $body['context']['effective_through']];
    return [];
});
$dateQuery = static function (DateTimeImmutable $at, ?DateTimeImmutable $through) use ($dateClient, $resolutionContext) {
    $scope = new ResourceReferenceResolutionContext(null, $resolutionContext->actor, $at, 'sample.date', effectiveThrough: $through);
    return $dateClient->query('sample-owner.worker', $scope)->whereIn('id', ['one']);
};
$dates = $dateClient->queryBatch([
    $dateQuery($utc, null), $dateQuery($seoul, null),
    $dateQuery($utc, $utc), $dateQuery($utc, $seoul), $dateQuery(clone $utc, clone $seoul),
])->get();
assert($dates['status'] === 'success' && count($dates['data']) === 5);
assert($dateReads === [
    [$utc->format(DATE_ATOM), null], [$seoul->format(DATE_ATOM), null],
    [$utc->format(DATE_ATOM), $utc->format(DATE_ATOM)], [$utc->format(DATE_ATOM), $seoul->format(DATE_ATOM)],
]);

$repeated = $dateClient->query('sample-owner.worker', $resolutionContext)->whereIn('id', ['a', 'a']);
assert($repeated->snapshot($dateClient)['context'] === $resolutionContext);
$beforeDates = count($dateReads);
$invalidIds = $dateClient->query('sample-owner.worker', $resolutionContext)->whereIn('id', ['']);
$invalidResults = $dateClient->queryBatch(array_fill(0, 100, $invalidIds))->get();
assert(count($invalidResults['data']) === 100 && $invalidResults['status'] === 'error' && count($dateReads) === $beforeDates);
$duplicateResults = $dateClient->queryBatch(array_fill(0, 100, $repeated))->get();
assert(count($duplicateResults['data']) === 100 && count($dateReads) === $beforeDates + 1);
$duplicateResults['data'][0]['data'][] = 'local change';
assert($duplicateResults['data'][99]['data'] === []);
