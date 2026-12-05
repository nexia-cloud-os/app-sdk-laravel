<?php

declare(strict_types=1);

namespace Nexia\Agent;

use InvalidArgumentException;
use Nexia\ResourceReference\ResourceRef;

/** References registered Resource models and their declared fields. */
final readonly class SignalModelSource
{
    /**
     * @param array<string, string> $dates
     * @param list<array{field: string, operator: string, value?: mixed}> $conditions
     * @param array<string, array{resource_key: string, local_field: string, permission: string}> $references
     */
    public function __construct(
        public string $resourceKey,
        public array $dates = [],
        public array $conditions = [],
        public array $references = [],
        public ?string $hrefTemplate = null,
    ) {
        if (! self::resourceIdentity($resourceKey) || count($dates) > 32 || count($references) > 16
            || ! array_is_list($conditions) || count($conditions) > 32) {
            throw new InvalidArgumentException('Invalid Signal model source.');
        }
        if ($hrefTemplate !== null && (strlen($hrefTemplate) > 390
            || ! str_starts_with($hrefTemplate, '/apps/'.strstr($resourceKey, '.', true).'/')
            || substr_count($hrefTemplate, '{id}') !== 1
            || ! preg_match('~\A/apps/(?:[A-Za-z0-9_-]+/)*(?:[A-Za-z0-9_-]+|\{id\})(?:/(?:[A-Za-z0-9_-]+|\{id\}))*\z~D', $hrefTemplate))) {
            throw new InvalidArgumentException('Invalid Signal model link template.');
        }

        foreach ($references as $alias => $reference) {
            if (! self::name($alias) || ! is_array($reference) || count($reference) !== 3
                || ! is_string($reference['resource_key'] ?? null) || ! self::resourceIdentity($reference['resource_key'])
                || ! self::name($reference['local_field'] ?? null) || ! is_string($reference['permission'] ?? null)
                || strlen($reference['permission']) > 191
                || $reference['permission'] !== $reference['resource_key'].'.read') {
                throw new InvalidArgumentException('Invalid Signal model reference.');
            }
        }
        foreach ($dates as $key => $field) {
            if (! self::name($key) || ! $this->validField($field)) {
                throw new InvalidArgumentException('Invalid Signal model date field.');
            }
        }
        foreach ($conditions as $condition) {
            if (! is_array($condition) || array_diff(array_keys($condition), ['field', 'operator', 'value']) !== []
                || ! $this->validField($condition['field'] ?? null) || ! self::validConditionValue($condition)) {
                throw new InvalidArgumentException('Invalid Signal model condition.');
            }
        }
    }

    public static function fromArray(array $data): self
    {
        if (array_diff(array_keys($data), ['resource_key', 'dates', 'conditions', 'references', 'href_template']) !== []
            || ! is_string($data['resource_key'] ?? null)
            || (array_key_exists('href_template', $data) && ! is_string($data['href_template']))) {
            throw new InvalidArgumentException('Invalid Signal model source.');
        }
        foreach (['dates', 'conditions', 'references'] as $field) {
            if (array_key_exists($field, $data) && ! is_array($data[$field])) {
                throw new InvalidArgumentException('Invalid Signal model source fields.');
            }
        }

        return new self($data['resource_key'], $data['dates'] ?? [], $data['conditions'] ?? [], $data['references'] ?? [],
            $data['href_template'] ?? null);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'resource_key' => $this->resourceKey,
            ...($this->dates === [] ? [] : ['dates' => $this->dates]),
            ...($this->conditions === [] ? [] : ['conditions' => $this->conditions]),
            ...($this->references === [] ? [] : ['references' => $this->references]),
            ...($this->hrefTemplate === null ? [] : ['href_template' => $this->hrefTemplate]),
        ];
    }

    private static function resourceIdentity(string $key): bool
    {
        $owner = strstr($key, '.', true);

        return is_string($owner) && ResourceRef::hasCanonicalIdentity($owner, $key);
    }

    private static function name(mixed $value): bool
    {
        return is_string($value) && (bool) preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $value);
    }

    private function validField(mixed $field): bool
    {
        if (! is_string($field)) {
            return false;
        }
        $parts = explode('.', $field);
        if (count($parts) === 1) {
            return self::name($parts[0]);
        }

        return count($parts) === 2 && isset($this->references[$parts[0]]) && self::name($parts[1]);
    }

    private static function validConditionValue(array $condition): bool
    {
        $value = $condition['value'] ?? null;

        return match ($condition['operator'] ?? null) {
            'eq', 'neq', 'lt', 'lte', 'gt', 'gte' => self::validValue($value),
            'in', 'not_in' => is_array($value) && array_is_list($value) && $value !== [] && count($value) <= 100
                && count(array_filter($value, self::validValue(...))) === count($value),
            'is_null', 'is_not_null' => ! array_key_exists('value', $condition),
            default => false,
        };
    }

    private static function validValue(mixed $value): bool
    {
        return is_bool($value) || is_int($value) || (is_float($value) && is_finite($value))
            || (is_string($value) && strlen($value) <= 1000 && preg_match('//u', $value) === 1);
    }
}
