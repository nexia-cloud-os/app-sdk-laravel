<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Collection;

/** @internal Eloquent selects the targets. Only Core changes the shared records. */
final class DirectoryBuilder extends Builder
{
    public ?Closure $modelUpdate = null;

    public function __construct(Query $query, private readonly Closure $write, private readonly string $inactive)
    {
        parent::__construct($query);
    }

    public function insert(array $values): bool
    {
        if ($values === []) {
            return true;
        }
        $rows = array_is_list($values) ? $values : [$values];
        $this->commit(array_map(static fn (array $fields) => ['attributes' => $fields], $rows));

        return true;
    }

    public function insertGetId(array $values, $sequence = null)
    {
        // Never commit a write and then discover that the requested identity is unavailable.
        $key = $this->model->getKeyName();
        if ($sequence !== null && ! in_array($sequence, [$key, 'id', 'public_id'], true)) {
            throw new \InvalidArgumentException('Directory inserts return key or public_id.');
        }
        $row = ($this->write)(['attributes' => $values]);

        return $row[$sequence === 'public_id' ? 'public_id' : $key];
    }

    public function insertUsing(array $columns, $query): int
    {
        // Let Laravel compile closures, relations, scopes and bindings on the source connection.
        $connection = $query instanceof Query || $query instanceof Builder || $query instanceof Relation
            ? $query->getConnection()
            : $this->getConnection();
        $source = $connection->query()->fromSub($query, 'directory_source');
        $records = [];
        foreach ($source->cursor() as $row) {
            $fields = (array) $row;

            $records[] = ['attributes' => $columns === [] || $columns === ['*'] ? $fields : array_combine($columns, array_values($fields))];
        }

        return $records === [] ? 0 : $this->commit($records);
    }

    public function updateOrInsert(array $attributes, array|callable $values = []): bool
    {
        // Pin the selected ID once. A second lookup after exists() could update a different row.
        $ids = (clone $this)->callScope(fn (Builder $query) => $query->where($attributes))->limit(1)->targetIds();
        $exists = $ids->isNotEmpty();
        $fields = is_array($values) ? $values : $values($exists);
        if (! $exists) {
            return $this->insert(array_merge($attributes, $fields));
        }

        return $fields === [] || $this->updateTargets($ids, $fields) === 1;
    }

    public function update(array $values)
    {
        if ($this->modelUpdate !== null) {
            ($this->modelUpdate)($values);

            return 1;
        }

        return $values === [] ? 0 : $this->updateTargets($this->targetIds(), $values);
    }

    private function targetIds(): Collection
    {
        $query = (clone $this)->toBase();
        // Preserve the selected columns on both sides of a union and any aggregate aliases in HAVING.
        $targets = $query->unions || $query->groups || $query->havings
            ? $query->newQuery()->fromSub($query, 'directory_targets')->select('directory_targets.public_id')
            : $query->select($this->model->qualifyColumn('public_id'));

        $ids = [];
        foreach ($targets->cursor() as $target) {
            $ids[$target->public_id] = $target->public_id;
        }

        return collect(array_values($ids));
    }

    private function updateTargets(Collection $ids, array $values): int
    {
        if ($ids->isEmpty()) {
            return 0;
        }
        $records = [];
        foreach ($ids->sort()->lazy()->chunk(100) as $chunk) {
            $profiles = $this->model instanceof Party ? Party::details($chunk->all()) : null;
            foreach ($chunk as $id) {
                $record = ['public_id' => $id, 'attributes' => $values];
                if ($profiles !== null) {
                    $record['revision'] = $profiles->get(strtolower($id))?->revision ?? throw new \LogicException('Party profile unavailable.');
                }
                $records[] = $record;
            }
        }

        return $this->commit($records);
    }

    public function delete()
    {
        return $this->update(['status' => $this->inactive]);
    }

    public function restore()
    {
        // Laravel groups preceding orWhere branches before applying the lifecycle condition.
        return (clone $this)->callScope(fn (Builder $query) => $this->model instanceof User
            ? $query->onlyTrashed()
            : $query->where($this->model->qualifyColumn('status'), $this->inactive)
        )->update(['status' => 'active']);
    }

    private function commit(array $records): int
    {
        return ($this->write)(['records' => $records])['affected'];
    }
}
