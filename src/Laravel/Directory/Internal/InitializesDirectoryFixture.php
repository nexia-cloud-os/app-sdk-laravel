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
        $this->db->statement($create.'nexia_directory_legal_entities (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, code TEXT, active INTEGER, party_public_id TEXT, status TEXT)');
        $this->db->statement($create.'nexia_directory_operating_units (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, code TEXT, parent_key INTEGER, classification TEXT, accent_color TEXT, status TEXT, effective_from DATE, effective_until DATE, name TEXT GENERATED ALWAYS AS (display_label) STORED, unit_type TEXT GENERATED ALWAYS AS (classification) STORED, visual_color TEXT GENERATED ALWAYS AS (accent_color) STORED)');
        $this->db->statement($create.'nexia_directory_query_users (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, party_key INTEGER, verified INTEGER, deleted_at TEXT)');
        $this->db->statement($create."nexia_directory_parties (key INTEGER PRIMARY KEY, public_id TEXT, display_label TEXT, person INTEGER, organization INTEGER, archived INTEGER, deleted_at TEXT, display_name TEXT, legal_name TEXT, merged_into_party_id INTEGER,
            type TEXT GENERATED ALWAYS AS (CASE WHEN person = 1 THEN 'person' WHEN organization = 1 THEN 'organization' END) STORED,
            status TEXT GENERATED ALWAYS AS (CASE WHEN archived = 1 THEN 'archived' ELSE 'active' END) STORED)");
        $this->db->statement($create.'nexia_directory_query_sites (key INTEGER PRIMARY KEY, public_id TEXT, label TEXT, code TEXT, type TEXT, timezone TEXT, address TEXT, status TEXT, effective_from DATE, effective_until DATE, name TEXT GENERATED ALWAYS AS (label) STORED, site_type TEXT GENERATED ALWAYS AS (type) STORED)');
        // Host registrations outlive individual tests when a test double captures the application.
        $weak = WeakReference::create($this);
        $fixture = static fn () => $weak->get() ?? throw new LogicException('Directory fixture expired.');
        $unsupported = static fn () => throw new LogicException('No fixture for this host operation.');
        $this->parties = $this->partyReplies();
        (new DirectoryHost($fixture, $fixture, static fn () => $fixture()->parties, $unsupported, $fixture, $fixture, projection: static fn () => $fixture()->db))->install();
    }
}
