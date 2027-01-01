<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Read the selected projection. Only host-backed model saves may mutate master data. */
abstract class DirectoryModel extends Model
{
    protected const INACTIVE = 'inactive';

    protected $guarded = [];

    protected $primaryKey = 'key';

    public $timestamps = false;

    protected function insertAndSetId(Builder $query, $attributes)
    {
        $this->persistRecord(null, null, $attributes);
    }

    protected function performUpdate(Builder $query)
    {
        // Laravel owns dirty tracking, event cancellation and the saved model lifecycle.
        $query->modelUpdate = $this->updateRecord(...);

        return parent::performUpdate($query);
    }

    private function persistRecord(?string $id, ?string $revision, array $attributes, array $expected = []): void
    {
        $row = self::write([
            'attributes' => $attributes,
            ...($expected === [] ? [] : ['expected' => $expected]),
            ...($id === null ? [] : ['public_id' => $id]),
            ...($revision === null ? [] : ['revision' => $revision]),
        ]);
        // Do not retain write-only inputs (credentials, correction reasons) as persisted columns.
        $this->setRawAttributes($row);
    }

    private static function write(array $input): array
    {
        $save = static::directoryHost()->save ?? throw new \LogicException('This host does not support directory writes.');

        return $save(static::RESOURCE, $input);
    }

    public function newEloquentBuilder($query)
    {
        return new DirectoryBuilder($query, self::write(...), static::INACTIVE);
    }

    protected function performDeleteOnModel()
    {
        $this->updateRecord(['status' => static::INACTIVE]);
        $this->syncOriginal();
    }

    public function restore()
    {
        if (! $this->exists || $this->fireModelEvent('restoring') === false) {
            return false;
        }
        $this->updateRecord(['status' => 'active']);
        $this->syncOriginal();
        $this->fireModelEvent('restored', false);

        return true;
    }

    private function updateRecord(array $attributes): void
    {
        $id = $this->getRawOriginal('public_id') ?? throw new \LogicException('Select public_id before saving.');
        $revision = $this->getRawOriginal('revision');
        $expected = $revision === null ? array_intersect_key($this->getRawOriginal(), $attributes) : [];
        if ($revision === null && $this instanceof Party) {
            $profile = Party::details([$id])->get(strtolower($id));
            $revision = $profile?->revision ?? throw new \LogicException('Party profile unavailable.');
            foreach ($expected as $field => $original) {
                if ($profile->getRawOriginal($field) !== $original) {
                    throw new \LogicException('Party changed. Reload before saving.');
                }
            }
            $expected = [];
        }
        $this->persistRecord($id, $revision, $attributes, $this instanceof User ? [] : $expected);
    }

    protected static function directoryProjection(): ?\Illuminate\Database\Connection
    {
        return null;
    }

    public function getTable()
    {
        $table = parent::getTable();

        return static::directoryProjection() instanceof \Illuminate\Database\PostgresConnection
            ? str_replace('public.', 'pg_temp.', $table)
            : $table;
    }

    public function getConnection()
    {
        return static::directoryProjection() ?? parent::getConnection();
    }

    protected function newBaseQueryBuilder(): DirectoryQueryBuilder
    {
        return new DirectoryQueryBuilder($this->getConnection());
    }
}
