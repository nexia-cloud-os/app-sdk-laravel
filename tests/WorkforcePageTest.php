<?php

declare(strict_types=1);

use Nexia\Foundation\Contracts\WorkforceHandover;
use Nexia\Foundation\Contracts\WorkforcePublicationControl;
use Nexia\Foundation\Contracts\WorkforcePublications;
use Nexia\Foundation\WorkforceAssignments;
use Nexia\Foundation\WorkforcePage;
use Nexia\Support\CanonicalPayloadFingerprint;

require __DIR__.'/register-source-autoload.php';

assert(WorkforcePublications::OPERATION === 'workforce.stage');
assert(WorkforcePublicationControl::OPERATION === 'workforce.control');
assert(WorkforceHandover::READ === 'workforce.handover_relationships');
assert(WorkforceAssignments::KEY === 'core.worker_assignment');

$capture = '714aa55b-423c-47cd-8f30-bb9075425820';
$batch = 'b5741964-32f5-468c-8fc1-438dfa9c1569';
$row = ['type' => 'worker', 'id' => 'a63a3865-d635-46f6-88dc-4fffcb11bd66', 'revision' => 1,
    'fact' => ['worker_number' => 'W1', 'party_key' => 7, 'merged_into' => null, 'deleted' => false]];
$page = new WorkforcePage($capture, $batch, null, 0, true, [$row]);
$wire = $page->toArray();
assert(WorkforcePage::fromArray($wire)->toArray() === $wire);
assert(CanonicalPayloadFingerprint::sha256($wire) === CanonicalPayloadFingerprint::sha256(array_reverse($wire, true)));
$seal = new WorkforcePage($capture, $row['id'], $batch, 0, true, [], sealed: true);
assert(WorkforcePage::fromArray($seal->toArray())->sealed);
assert(count($wire) === 6);
foreach ([
    ['sealed' => true], ['sealed' => false], ['sealed' => 'true'], ['sealed' => true, 'rows' => []],
    ['sealed' => true, 'previous_batch_id' => $row['id']],
    ['rows' => [$row, $row]], ['part' => -1], ['last' => 'true'], ['other' => 42],
    ['rows' => [[...$row, 'fact' => null]]],
    ['rows' => [[...$row, 'fact' => [...$row['fact'], 'private_note' => 'forbidden']]]],
    ['rows' => [[...$row, 'fact' => [...$row['fact'], 'deleted' => 0]]]],
    ['rows' => [[...$row, 'type' => 'payroll']]],
] as $invalid) {
    try {
        WorkforcePage::fromArray($invalid + $wire);
        throw new RuntimeException('Unsafe workforce input was accepted.');
    } catch (InvalidArgumentException) {
    }
}
