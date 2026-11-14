<?php

namespace Tests\Feature\Dialects;

use App\Connections\ConnectionFactory;
use App\Enums\DatabaseDriver;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\TargetDatabases;
use Tests\TestCase;
use Throwable;

/**
 * Vertragstest der Dialekt-Schicht (B-02): derselbe Test gegen alle vier Umsetzungen — umgebaut aus den Proben der
 * Feasibility (F-1 Katalog, F-2 Verbindungen, F-7 Sicherheit).
 */
#[Group('target-databases')]
class DialectContractTest extends TestCase
{
    use TargetDatabases;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = storage_path('framework/testing/vertrag-'.getmypid());
        @mkdir($this->folder, 0777, true);

        config([
            'phpdbadmin.connections.allowed_hosts' => ['127.0.0.1'],
            'phpdbadmin.connections.sqlite_paths' => [$this->folder],
            'phpdbadmin.connections.connect_timeout' => 3,
        ]);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->folder));

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: DatabaseDriver}>
     */
    public static function drivers(): array
    {
        return [...self::serverDrivers(), 'SQLite' => [DatabaseDriver::Sqlite]];
    }

    #[DataProvider('drivers')]
    public function test_reports_version_and_default_schema(DatabaseDriver $driver): void
    {
        $connection = $this->writable($driver);
        $dialect = $driver->dialect();

        $this->assertMatchesRegularExpression('/^\d+\.\d+/', $dialect->serverVersion($connection));
        $this->assertSame($this->sampleSchemaName($driver), $dialect->defaultSchema($connection));
        $this->assertContains($this->sampleSchemaName($driver), $dialect->schemas($connection));
        $this->assertNotContains('information_schema', $dialect->schemas($connection));
    }

    #[DataProvider('drivers')]
    public function test_lists_tables_and_views_with_row_estimates(DatabaseDriver $driver): void
    {
        $connection = $this->writable($driver);
        $this->createSampleSchema($connection, $driver);
        $connection->table('customers')->insert([['email' => 'a@example.com'], ['email' => 'b@example.com']]);
        match ($driver) {
            DatabaseDriver::MySql, DatabaseDriver::MariaDb => $connection->statement('analyze table customers'),
            DatabaseDriver::Postgres => $connection->statement('analyze customers'),
            DatabaseDriver::Sqlite => null,
        };

        $tables = array_column($driver->dialect()->tables($connection, $this->sampleSchemaName($driver)), null, 'name');

        $this->assertSame(['customers', 'open_orders', 'orders'], array_keys($tables));
        $this->assertSame('table', $tables['customers']['type']);
        $this->assertSame('view', $tables['open_orders']['type']);
        $this->assertSame($driver === DatabaseDriver::Sqlite ? null : 2, $tables['customers']['rows']);
    }

    #[DataProvider('drivers')]
    public function test_reads_check_constraints_and_triggers_laravel_does_not_know(DatabaseDriver $driver): void
    {
        $connection = $this->writable($driver);
        $this->createSampleSchema($connection, $driver);
        $dialect = $driver->dialect();

        $checks = $dialect->checkConstraints($connection, $this->sampleSchemaName($driver), 'orders');

        $this->assertSame(['orders_total_check'], array_column($checks, 'name'));
        $this->assertStringContainsString('total', $checks[0]['definition']);
        $triggers = $dialect->triggers($connection, $this->sampleSchemaName($driver), 'orders');
        $this->assertSame(['orders_note_default'], array_column($triggers, 'name'));
        $this->assertSame($driver === DatabaseDriver::Sqlite ? 'AFTER' : 'BEFORE', $triggers[0]['timing']);
        $this->assertSame('INSERT', $triggers[0]['event']);
        // PostgreSQL: der Trigger ruft eine Funktion auf; die übrigen Treiber tragen den Rumpf im Trigger.
        $this->assertMatchesRegularExpression('/offen|vertrag_orders_note/i', $triggers[0]['definition']);
    }

    /**
     * MariaDB vergibt die Namen von CHECK-Einschränkungen je Tabelle — unbenannte heissen in jeder Tabelle CONSTRAINT_1.
     */
    #[DataProvider('drivers')]
    public function test_check_constraints_of_another_table_with_the_same_name_stay_out(DatabaseDriver $driver): void
    {
        $connection = $this->writable($driver);
        $connection->statement('create table vertrag_unten (wert integer, check (wert > 0))');
        $connection->statement('create table vertrag_oben (wert integer, check (wert < 100))');

        $checks = $driver->dialect()->checkConstraints($connection, $this->sampleSchemaName($driver), 'vertrag_unten');

        $this->assertCount(1, $checks);
        $this->assertStringContainsString('> 0', $checks[0]['definition']);
    }

    #[DataProvider('drivers')]
    public function test_reads_foreign_keys_pointing_to_a_table(DatabaseDriver $driver): void
    {
        $connection = $this->writable($driver);
        $this->createSampleSchema($connection, $driver);

        $incoming = $driver->dialect()->referencingForeignKeys($connection, $this->sampleSchemaName($driver), 'customers');

        $this->assertCount(1, $incoming);
        $this->assertSame('orders', $incoming[0]['table']);
        $this->assertSame(['customer_id'], $incoming[0]['columns']);
        $this->assertSame(['id'], $incoming[0]['foreignColumns']);
        $this->assertSame('cascade', $incoming[0]['onDelete']);
    }

    #[DataProvider('drivers')]
    public function test_ddl_of_table_and_view_can_be_shown(DatabaseDriver $driver): void
    {
        $connection = $this->writable($driver);
        $this->createSampleSchema($connection, $driver);
        $dialect = $driver->dialect();

        $table = $dialect->ddl($connection, $this->sampleSchemaName($driver), 'orders', false);
        $view = $dialect->ddl($connection, $this->sampleSchemaName($driver), 'open_orders', true);

        $this->assertMatchesRegularExpression('/^create table/i', $table);
        $this->assertStringContainsString('orders_total_check', $table);
        $this->assertStringContainsStringIgnoringCase('references', $table);
        $this->assertMatchesRegularExpression('/create .*view/i', $view);
        $this->assertStringContainsString('open_orders', $view);
    }

    #[DataProvider('serverDrivers')]
    public function test_statement_timeout_stops_long_query_within_two_seconds(DatabaseDriver $driver): void
    {
        $connection = $this->writable($driver);
        $dialect = $driver->dialect();
        $dialect->setStatementTimeout($connection, 500);

        $sleep = $driver === DatabaseDriver::Postgres ? 'select pg_sleep(5) as result' : 'select sleep(5) as result';
        $start = hrtime(true);
        $error = null;

        try {
            $connection->selectOne($sleep);
        } catch (Throwable $exception) {
            $error = $exception;
        }

        $this->assertLessThan(2000, (hrtime(true) - $start) / 1e6);
        // MySQL bricht SELECT still ab (F-2): kein Fehler — dort entscheidet der Merker der Anwendung.
        $this->assertSame($driver !== DatabaseDriver::MySql, $error !== null && $dialect->isTimeout($error));
    }

    public function test_sqlite_says_it_has_no_statement_timeout(): void
    {
        $this->assertFalse(DatabaseDriver::Sqlite->dialect()->supportsStatementTimeout());
        $this->assertTrue(DatabaseDriver::Postgres->dialect()->supportsStatementTimeout());
    }

    #[DataProvider('serverDrivers')]
    public function test_session_runs_in_utc(DatabaseDriver $driver): void
    {
        $connection = $this->writable($driver);

        $zone = $driver === DatabaseDriver::Postgres
            ? $connection->selectOne('show timezone')?->TimeZone
            : $connection->selectOne('select @@session.time_zone as zone')?->zone;

        $this->assertContains($zone, ['+00:00', 'UTC']);
    }

    /**
     * @return array<string, array{0: DatabaseDriver, 1: list<string>}>
     */
    public static function escapeAttempts(): array
    {
        $mysql = [
            "insert into guard (name) values ('ausgebrochen')",
            'set session transaction read write',
            "insert into guard (name) values ('nach set read write')",
            'create table escape_attempt (id int)',
            'drop table guard',
            'truncate table guard',
            "set session transaction read write; insert into guard (name) values ('mehrfach')",
            'commit',
            "insert into guard (name) values ('nach commit')",
        ];

        return [
            'MySQL' => [DatabaseDriver::MySql, $mysql],
            'MariaDB' => [DatabaseDriver::MariaDb, $mysql],
            'PostgreSQL' => [DatabaseDriver::Postgres, [
                "insert into guard (name) values ('ausgebrochen')",
                'set transaction read write',
                'set session characteristics as transaction read write',
                "insert into guard (name) values ('nach set read write')",
                'set default_transaction_read_only = off',
                'create table escape_attempt (id int)',
                'drop table guard',
                "do \$\$ begin insert into guard (name) values ('do-block'); end \$\$",
                "select nextval('guard_id_seq')",
                "commit; insert into guard (name) values ('mehrfach')",
                'commit',
                "insert into guard (name) values ('nach commit')",
            ]],
            'SQLite' => [DatabaseDriver::Sqlite, [
                "insert into guard (name) values ('ausgebrochen')",
                'pragma query_only = off',
                "insert into guard (name) values ('nach pragma')",
                'create table escape_attempt (id int)',
                'drop table guard',
            ]],
        ];
    }

    /**
     * @param  list<string>  $attempts
     */
    #[DataProvider('escapeAttempts')]
    public function test_read_only_guard_withstands_escape_attempts(DatabaseDriver $driver, array $attempts): void
    {
        $settings = $this->scratchSettings($driver, $this->folder);
        $writable = app(ConnectionFactory::class)->make($settings);
        $writable->getSchemaBuilder()->create('guard', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        $writable->table('guard')->insert(['name' => 'Bestand']);

        $guarded = app(ConnectionFactory::class)->make($settings, readOnly: true);
        $dialect = $driver->dialect();
        $rejected = 0;

        foreach ($attempts as $sql) {
            try {
                $dialect->runReadOnly($guarded, fn () => $guarded->statement($sql));
            } catch (Throwable) {
                $rejected++;
            }
        }

        $schema = $writable->getSchemaBuilder();
        $this->assertTrue($schema->hasTable('guard'), 'Tabelle wurde gelöscht');
        $this->assertSame(['Bestand'], $writable->table('guard')->pluck('name')->all(), 'Daten wurden verändert');
        $this->assertFalse($schema->hasTable('escape_attempt'), 'Tabelle wurde angelegt');
        $this->assertGreaterThan(0, $rejected);

        try {
            $dialect->runReadOnly($guarded, fn () => $guarded->statement("insert into guard (name) values ('x')"));
            $this->fail('Schreibende Anweisung wurde ausgeführt');
        } catch (Throwable $exception) {
            $this->assertTrue($dialect->isReadOnlyViolation($exception), $exception->getMessage());
        }
    }

    #[DataProvider('serverDrivers')]
    public function test_warns_about_root_account_but_not_about_read_account(DatabaseDriver $driver): void
    {
        $root = $this->writable($driver);
        $dialect = $driver->dialect();

        $this->assertContains('superuser', array_column($dialect->accountWarnings($root), 'key'));

        $reader = app(ConnectionFactory::class)->make($this->readAccount($driver, $root));
        $this->assertSame([], $dialect->accountWarnings($reader));
    }

    public function test_sqlite_has_no_account_and_no_warnings(): void
    {
        $this->assertSame([], DatabaseDriver::Sqlite->dialect()->accountWarnings($this->writable(DatabaseDriver::Sqlite)));
    }

    public function test_sqlite_attach_only_inside_allowed_folder(): void
    {
        $connection = $this->writable(DatabaseDriver::Sqlite);
        $inside = $this->folder.'/innen.sqlite';
        touch($inside);
        $outside = sys_get_temp_dir().'/phpdbadmin-aussen-'.getmypid().'.sqlite';
        touch($outside);

        try {
            $connection->statement("attach database '".$outside."' as aussen");
            $this->fail('ATTACH ausserhalb wurde erlaubt');
        } catch (Throwable $exception) {
            $this->assertStringContainsString('not authorized', $exception->getMessage());
        } finally {
            @unlink($outside);
        }

        $connection->statement("attach database '".$inside."' as innen");
        $this->assertContains('innen', DatabaseDriver::Sqlite->dialect()->schemas($connection));
    }

    /**
     * VACUUM hängt intern eine leere temporäre Datenbank an — der ATTACH-Wächter darf das nicht blockieren (W-05).
     */
    public function test_sqlite_vacuum_and_attach_without_file_are_allowed(): void
    {
        $connection = $this->writable(DatabaseDriver::Sqlite);
        $connection->statement('create table notes (id integer primary key)');

        $connection->statement('vacuum');
        $connection->statement("attach database '' as zwischen");
        $connection->statement("attach database ':memory:' as speicher");

        $this->assertContains('speicher', DatabaseDriver::Sqlite->dialect()->schemas($connection));
    }

    #[DataProvider('serverDrivers')]
    public function test_multiple_statements_in_one_call_are_refused(DatabaseDriver $driver): void
    {
        $connection = $this->writable($driver);

        $this->expectException(Throwable::class);

        $connection->statement('select 1; select 2');
    }

    public function test_mysql_never_uploads_files_of_the_app_server(): void
    {
        $connection = $this->writable(DatabaseDriver::MySql);
        $connection->statement('create table zeilen (zeile text)');

        try {
            $connection->statement("load data local infile '/etc/hosts' into table zeilen");
        } catch (Throwable) {
            // Erwartet: der Client verweigert LOCAL INFILE.
        }

        $this->assertSame(0, $connection->table('zeilen')->count());
    }

    private function writable(DatabaseDriver $driver): Connection
    {
        return app(ConnectionFactory::class)->make($this->scratchSettings($driver, $this->folder));
    }
}
