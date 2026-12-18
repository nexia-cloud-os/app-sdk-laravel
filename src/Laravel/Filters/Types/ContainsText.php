<?php

declare(strict_types=1);

namespace Nexia\Laravel\Filters\Types;

use Illuminate\Database\Eloquent\Builder;
use Nexia\Laravel\Filters\Contracts\Filter;

final readonly class ContainsText implements Filter
{
    public function __construct(private string $column) {}

    public function apply(Builder $query, mixed $value): void
    {
        if (! is_string($value)) {
            throw new \InvalidArgumentException('Expected one text filter value.');
        }

        $query->whereLike($this->column, '%'.addcslashes($value, '\\%_').'%');
    }
}
