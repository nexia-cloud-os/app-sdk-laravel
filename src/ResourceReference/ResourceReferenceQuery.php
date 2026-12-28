<?php

declare(strict_types=1);

namespace Nexia\ResourceReference;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;

/** Immutable selector for a single owner-authorized Resource Reference read. */
final class ResourceReferenceQuery
{
    private array $options = [];
    private array $filters = [];
    private ?string $sort = null;
    private ?DateTimeImmutable $asOf = null;
    private ?DateTimeImmutable $through = null;
    private bool $hasThrough = false;
    private bool $providerFilters = false;

    /** @internal */
    public function __construct(
        private readonly object $owner,
        private readonly string $resourceKey,
        private readonly ResourceReferenceResolutionContext $context,
        private readonly Closure $run,
    ) {
        if (func_num_args() > 4) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }
    }

    public function where(string $field, mixed $value): self
    {
        if (func_num_args() > 2) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        return $this->whereInValue($field, $value, false);
    }

    public function whereIn(string $field, array $values): self
    {
        if (func_num_args() > 2) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        return $this->whereInValue($field, $values, true);
    }

    private function whereInValue(string $field, mixed $value, bool $multiple): self
    {
        $next = clone $this;
        if ($field === 'id') {
            $key = $multiple ? 'ids' : 'id';
            if (array_key_exists($key, $next->options)) {
                $next->options['_invalid'] = true;
            }
            $next->options[$key] = $value;

            return $next;
        }
        if (array_key_exists($field, $next->filters) || array_key_exists($field, $this->context->filters)) {
            $next->options['_invalid'] = true;
        }
        // Provider filters travel as strings. PHP's default cast of false is an empty string.
        $encode = static fn (mixed $item): mixed => is_bool($item) || is_int($item) ? (string) (int) $item : $item;
        $next->filters[$field] = $multiple ? array_map($encode, $value) : $encode($value);

        return $next;
    }

    public function search(string $query): self
    {
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        return $this->option('search', $query);
    }

    public function searches(array $queries): self
    {
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        return $this->option('queries', $queries);
    }

    public function complete(): self
    {
        if (func_num_args() > 0) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        return $this->option('complete', true);
    }

    public function limit(int $limit): self
    {
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        return $this->option('limit', $limit);
    }

    public function page(int $page, int $perPage = 25): self
    {
        if (func_num_args() > 2) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        return $this->options(func_num_args() === 1 ? ['page' => $page] : ['page' => $page, 'per_page' => $perPage]);
    }

    public function effectiveRange(DateTimeImmutable $from, DateTimeImmutable $until): self
    {
        if (func_num_args() > 2) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        return $this->options(['from' => $from, 'until' => $until]);
    }

    public function asOf(DateTimeImmutable $asOf): self
    {
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        $next = clone $this;
        if ($next->asOf !== null) {
            $next->options['_invalid'] = true;
        }
        $next->asOf = $asOf;

        return $next;
    }

    public function effectiveThrough(?DateTimeImmutable $through): self
    {
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        $next = clone $this;
        if ($next->hasThrough) {
            $next->options['_invalid'] = true;
        }
        $next->through = $through;
        $next->hasThrough = true;

        return $next;
    }

    public function orderBy(string $field, string $direction = 'asc'): self
    {
        if (func_num_args() > 2) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        $next = clone $this;
        if ($next->sort !== null || $this->context->sort !== null
            || str_starts_with($field, '-') || ! in_array($direction, ['asc', 'desc'], true)) {
            $next->options['_invalid'] = true;
        }
        $next->sort = ($direction === 'desc' ? '-' : '').$field;

        return $next;
    }

    /** Delegate context filters and sort to the provider. Fluent fields always require schema validation. */
    public function useProviderFilters(): self
    {
        if (func_num_args() > 0) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        $next = clone $this;
        $next->providerFilters = true;

        return $next;
    }

    private function options(array $options): self
    {
        $next = clone $this;
        if (array_intersect_key($next->options, $options) !== []) {
            $next->options['_invalid'] = true;
        }
        $next->options = array_merge($next->options, $options);

        return $next;
    }

    private function option(string $key, mixed $value): self
    {
        return $this->options([$key => $value]);
    }

    /** @return array{status:string,data:array,page:?array,error:?array} */
    public function get(): array
    {
        if (func_num_args() > 0) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        $request = $this->snapshot($this->owner);

        return ($this->run)($request['resource_key'], $request['context'], $request['options']);
    }

    /** @internal */
    public function snapshot(object $owner): array
    {
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('Unexpected reference query arguments.');
        }

        if ($owner !== $this->owner) {
            return [];
        }
        $options = $this->options;
        // Check the final selector before any single or combined transport is chosen.
        $range = isset($options['from']);
        if (isset($options['page'])) {
            $options['per_page'] ??= $range ? 500 : 25;
            if ($options['page'] < 1 || $options['page'] > 100000
                || $options['per_page'] < 1 || $options['per_page'] > 1000) {
                $options['_invalid'] = true;
            }
        }
        if ((isset($options['search']) && mb_strlen($options['search']) > 160)
            || ($range && $options['from'] > $options['until'])
            || (isset($options['limit']) && ($options['limit'] < 1 || $options['limit'] > ($range ? 100000 : 100)))) {
            $options['_invalid'] = true;
        }
        $fluent = $this->filters !== [] || $this->sort !== null;
        if (($fluent || isset($options['page']) || isset($options['limit']))
            && array_intersect(array_keys($options), ['id', 'ids', 'queries', 'from', 'until', 'complete']) === []) {
            $options['search'] ??= '';
        }
        $context = $this->context;
        if ($fluent || $context->filters !== [] || $context->sort !== null) {
            if ($this->providerFilters && ! $fluent) {
                $options['_provider_filters'] = true;
            } elseif (isset($options['search'])) {
                // Normalize schema searches before choosing single or paired transport.
                $options['_query_schema'] = true;
                if (! isset($options['page'])) {
                    $options['page'] = 1;
                    $options['per_page'] = $options['limit'] ?? 25;
                    unset($options['limit']);
                }
            }
        }
        if ($this->asOf === null && ! $this->hasThrough && $this->filters === [] && $this->sort === null
            && $context->filters === []) {
            return ['resource_key' => $this->resourceKey, 'context' => $context, 'options' => $options];
        }
        try {
            $context = new ResourceReferenceResolutionContext(
                $context->legalEntity, $context->actor, $this->asOf ?? $context->asOf, $context->purpose,
                $context->operatingUnit, $context->includeProtectedValues,
                $this->hasThrough ? $this->through : $context->effectiveThrough,
                array_merge($context->filters, $this->filters), $this->sort ?? $context->sort,
            );
        } catch (InvalidArgumentException) {
            $options['_invalid'] = true;
        }

        return ['resource_key' => $this->resourceKey, 'context' => $context, 'options' => $options];
    }
}
