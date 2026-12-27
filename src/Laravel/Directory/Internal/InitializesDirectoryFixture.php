<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory\Internal;

use Illuminate\Database\PostgresConnection;
use Illuminate\Database\SQLiteConnection;
use LogicException;
use PDO;
use WeakReference;

/** @internal Application-scoped database and host setup for the standalone Directory fixture. */
trait InitializesDirectoryFixture
{
    private SQLiteConnection|PostgresConnection $db;
    private string $schema;

    public static function forTest(?PostgresConnection $connection = null): self
    {
        $app = app();
        if (PHP_SAPI !== 'cli' || (! class_exists(\PHPUnit\Framework\TestCase::class, false)
            && ! ($app instanceof \Illuminate\Foundation\Application && $app->bound('env') && $app->runningUnitTests()))) {
            throw new LogicException('Directory fixtures require a standalone test.');
        }

        if (! $app->bound(self::class)) {
            $app->instance(self::class, new self($connection));
        }
        $fixture = $app->make(self::class);
        if ($connection !== null && $fixture->db !== $connection) {
            throw new LogicException('Directory fixture already uses another connection.');
        }

        return $fixture;
    }

    private function __construct(?PostgresConnection $connection)
    {
        $this->db = $connection ?? new SQLiteConnection(new PDO('sqlite::memory:'));
        $this->schema = $connection === null ? 'public' : 'pg_temp';
        if ($connection === null) {
            $this->db->statement("ATTACH DATABASE ':memory:' AS public");
        }
        $create = $connection === null ? 'CREATE TABLE public.' : 'CREATE TEMPORARY TABLE pg_temp.';
        $this->db->statement($create.'nexia_directory_legal_entities (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, code TEXT, active INTEGER, party_public_id TEXT)');
        $this->db->statement($create.'nexia_directory_operating_units (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, code TEXT, parent_key INTEGER, classification TEXT, accent_color TEXT)');
        $this->db->statement($create.'nexia_directory_query_users (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, party_key INTEGER, verified INTEGER, deleted_at TEXT)');
        $this->db->statement($create.'nexia_directory_parties (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, person INTEGER, organization INTEGER, archived INTEGER, deleted_at TEXT)');
        $this->db->statement($create.'nexia_directory_query_sites (key INTEGER PRIMARY KEY, public_id TEXT, label TEXT, code TEXT, type TEXT, timezone TEXT, address TEXT)');
        // Host registrations outlive individual tests when a test double captures the application.
        $weak = WeakReference::create($this);
        $fixture = static fn () => $weak->get() ?? throw new LogicException('Directory fixture expired.');
        $unsupported = static fn () => throw new LogicException('No fixture for this host operation.');
        $this->parties = $this->partyReplies();
        (new DirectoryHost($fixture, $fixture, static fn () => $fixture()->parties, $unsupported, $fixture, $fixture, projection: static fn () => $fixture()->db))->install();
    }
}
