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
