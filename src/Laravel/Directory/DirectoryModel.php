<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory;

use Illuminate\Database\Eloquent\Model;

/** A basic directory read model on the selected App database connection. */
abstract class DirectoryModel extends Model
{
    protected $primaryKey = 'key';

    public $timestamps = false;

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
