<?php

declare(strict_types=1);

namespace Nexia\Foundation;

use InvalidArgumentException;
use Nexia\Support\CanonicalPayloadFingerprint;

/** One ordered fragment of a source transaction. Null facts are tombstones. */
final readonly class WorkforcePage
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D';

    private const PERIOD = [
        'status' => 'status', 'effective_from' => 'date', 'effective_until' => '?date',
        'is_primary' => 'bool', 'deleted' => 'bool',
    ];

    private const CLASSIFICATION = ['name' => 'name', 'sort_order' => 'order', 'active' => 'bool'];

    private const TYPES = [
        'worker' => ['party_key' => 'key', 'worker_number' => 'number', 'merged_into' => '?uuid', 'deleted' => 'bool'],
        'relationship' => [
            ...self::PERIOD, 'worker_id' => 'uuid', 'legal_entity_key' => 'key', 'kind' => 'kind',
            'employee_number' => '?number',
        ],
        'assignment' => [
            ...self::PERIOD, 'relationship_id' => 'uuid', 'operating_unit_key' => '?key', 'site_key' => '?key',
            'manager_worker_id' => '?uuid', 'effective_sequence' => 'key', 'grade_id' => '?uuid', 'duty_title_id' => '?uuid',
            'requires_review' => 'bool',
        ],
        'grade' => self::CLASSIFICATION,
        'duty_title' => self::CLASSIFICATION,
    ];

    /** @param list<array{type:string,id:string,revision:int,fact:?array}> $rows */
    public function __construct(
        public string $captureId,
        public string $batchId,
        public ?string $previousBatchId,
        public int $part,
        public bool $last,
        public array $rows,
        public bool $sealed = false,
    ) {
        if (! self::valid('uuid', $captureId) || ! self::valid('uuid', $batchId)
            || ! self::valid('?uuid', $previousBatchId) || $previousBatchId === $batchId
            || $part < 0 || ! array_is_list($rows) || count($rows) > 50
            || ($sealed && ($previousBatchId === null || $rows !== []))
            || ($rows === [] && ($part !== 0 || ! $last))) {
            throw new InvalidArgumentException('Invalid workforce envelope.');
        }
        $seen = [];
        foreach ($rows as $row) {
            if (! is_array($row) || count($row) !== 4 || ! array_key_exists('fact', $row)
                || ! is_string($row['type'] ?? null) || ! isset(self::TYPES[$row['type']])
                || ! self::valid('uuid', $row['id'] ?? null) || ! is_int($row['revision'] ?? null)
                || $row['revision'] < ($previousBatchId === null ? 0 : 1)
                || isset($seen[$row['type']][$row['id']])) {
                throw new InvalidArgumentException('Invalid workforce change.');
            }
            $seen[$row['type']][$row['id']] = true;
            $fact = $row['fact'];
            if ($fact === null && $previousBatchId !== null) {
                continue;
            }
            $fields = self::TYPES[$row['type']];
            if (! is_array($fact) || count($fact) !== count($fields)) {
                throw new InvalidArgumentException('Unexpected workforce fields.');
            }
            foreach ($fields as $key => $type) {
                if (! array_key_exists($key, $fact) || ! self::valid($type, $fact[$key])) {
                    throw new InvalidArgumentException('Invalid workforce field.');
                }
            }
        }
        if (strlen(CanonicalPayloadFingerprint::json($this->toArray())) > 60000) {
            throw new InvalidArgumentException('Workforce page exceeds the callback budget.');
        }
    }

    public static function fromArray(array $input): self
    {
        $sealed = ($input['sealed'] ?? false) === true;
        if (count($input) !== ($sealed ? 7 : 6) || ! is_string($input['capture_id'] ?? null) || ! is_string($input['batch_id'] ?? null)
            || ! array_key_exists('previous_batch_id', $input) || ! self::valid('?uuid', $input['previous_batch_id'])
            || ! is_int($input['part'] ?? null) || ! is_bool($input['last'] ?? null) || ! is_array($input['rows'] ?? null)) {
            throw new InvalidArgumentException('Invalid workforce page.');
        }

        return new self($input['capture_id'], $input['batch_id'], $input['previous_batch_id'], $input['part'], $input['last'], $input['rows'], $sealed);
    }

    public function toArray(): array
    {
        return [
            'capture_id' => $this->captureId, 'batch_id' => $this->batchId, 'previous_batch_id' => $this->previousBatchId,
            ...($this->sealed ? ['sealed' => true] : []),
            'part' => $this->part, 'last' => $this->last, 'rows' => $this->rows,
        ];
    }

    private static function valid(string $type, mixed $value): bool
    {
        if ($type[0] === '?') {
            return $value === null || self::valid(substr($type, 1), $value);
        }

        return match ($type) {
            'uuid' => is_string($value) && preg_match(self::UUID, $value) === 1,
            'key', 'order' => is_int($value) && $value >= ($type === 'key' ? 1 : 0),
            'bool' => is_bool($value),
            'name', 'number' => is_string($value) && trim($value) !== '' && $value === trim($value)
                && ! str_contains($value, "\0") && mb_strlen($value) <= ($type === 'name' ? 160 : 64),
            'kind' => in_array($value, ['employment', 'contractor'], true),
            'status' => in_array($value, ['pending', 'planned', 'active', 'on_leave', 'ended', 'cancelled'], true),
            'date' => is_string($value) && preg_match('/\A(\d{4})-(\d\d)-(\d\d)\z/D', $value, $m) === 1
                && checkdate((int) $m[2], (int) $m[3], (int) $m[1]),
        };
    }
}
