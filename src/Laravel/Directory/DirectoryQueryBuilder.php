<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory;

use Illuminate\Database\Query\Builder;
use LogicException;

/** @internal Mass writes bypass Eloquent events, including on writable local snapshots. */
final class DirectoryQueryBuilder extends Builder
{
    private const MESSAGE = 'Directory SQL projections are read-only. Use the Eloquent builder or save the model.';

    public function insert(array $values): never
    {
        throw new LogicException(self::MESSAGE);
    }

    public function insertOrIgnore(array $values): never
    {
        throw new LogicException(self::MESSAGE);
    }

    public function insertGetId(array $values, $sequence = null): never
    {
        throw new LogicException(self::MESSAGE);
    }

    public function insertUsing(array $columns, $query): never
    {
        throw new LogicException(self::MESSAGE);
    }

    public function insertOrIgnoreUsing(array $columns, $query): never
    {
        throw new LogicException(self::MESSAGE);
    }

    public function update(array $values): never
    {
        throw new LogicException(self::MESSAGE);
    }

    public function updateFrom(array $values): never
    {
        throw new LogicException(self::MESSAGE);
    }

    public function updateOrInsert(array $attributes, array|callable $values = []): never
    {
        throw new LogicException(self::MESSAGE);
    }

    public function upsert(array $values, array|string $uniqueBy, ?array $update = null): never
    {
        throw new LogicException(self::MESSAGE);
    }

    public function delete($id = null): never
    {
        throw new LogicException(self::MESSAGE);
    }

    public function truncate(): never
    {
        throw new LogicException(self::MESSAGE);
    }
}
