<?php

declare(strict_types=1);

use Nexia\ResourceReference\ReferenceQueryFailure;
use Nexia\ResourceReference\ReferenceQueryResult;
use Nexia\ResourceReference\ResolvedResourceReference;

require dirname(__DIR__).'/vendor/autoload.php';

$item = new ResolvedResourceReference(appKey: 'sample-owner', resourceKey: 'sample-owner.worker', resourceId: '001',
    display: 'Worker', href: null, fields: [], asOf: new DateTimeImmutable, revision: 1, state: 'active');
$success = ['status' => 'success', 'data' => [$item], 'error' => null,
    'page' => ['number' => 2, 'last' => 3, 'perPage' => 5, 'total' => 14, 'hasMore' => true]];
assert(ReferenceQueryResult::byId($success) === ['001' => $item]);
$page = ReferenceQueryResult::page($success);
assert($page->items === [$item] && $page->currentPage === 2 && $page->total === 14 && $page->lastPage === 3);
$error = ['status' => 'error', 'data' => [], 'error' => ['code' => 'PAGE_UNAVAILABLE', 'httpStatus' => null]];
assert(ReferenceQueryResult::page($error) === null);
foreach (['items', 'page', 'byId'] as $method) {
    try {
        ReferenceQueryResult::$method([...$error, 'error' => ['code' => 'FORBIDDEN', 'httpStatus' => 403]]);
        throw new LogicException('An authorization error was lost.');
    } catch (ReferenceQueryFailure $e) {
        assert($e->queryCode === 'FORBIDDEN' && $e->httpStatus === 403);
    }
}
try {
    ReferenceQueryResult::items([...$success, 'data' => [$success]]);
    throw new LogicException('A batch was treated as a single result.');
} catch (UnexpectedValueException) {
}

$actor = new class implements Nexia\Identity\Contracts\Actor
{
    public function key(): int { return 1; }
    public function publicId(): string { return 'operator'; }
    public function displayLabel(): string { return 'Operator'; }
    public function partyKey(): ?int { return null; }
    public function isVerified(): bool { return true; }
};
$context = new Nexia\ResourceReference\ResourceReferenceResolutionContext(null, $actor, $item->asOf, 'test.read');
$host = new class($item) implements Nexia\ResourceReference\Contracts\ResourceReferenceQueries
{
    use Nexia\Testing\ReadsReferenceSelectors;

    public function __construct(private ResolvedResourceReference $item) {}

    public function authorized(string $key, Nexia\ResourceReference\ResourceReferenceResolutionContext $context): bool { return true; }
    public function hasProvider(string $key): bool { return true; }
    public function record(string $key, string $id): ?ResolvedResourceReference
    {
        return $id === $this->item->resourceId ? $this->item : null;
    }

    public function records(string $key, array $ids): array
    {
        return array_intersect_key(['001' => $this->item], array_flip($ids));
    }

    public function matchPage(): null { return null; }
};
$select = $host->query('sample-owner.worker', $context);
assert($select->where('id', '001')->get()['data'] === [$item]);
$batch = $host->queryBatch([$select->whereIn('id', ['001', '002']), $select->search('')->page(1)])->get();
assert($batch['status'] === 'partial');
assert($batch['data'][0]['data'] === [$item]);
assert($batch['data'][1]['error']['code'] === 'PAGE_UNAVAILABLE');
