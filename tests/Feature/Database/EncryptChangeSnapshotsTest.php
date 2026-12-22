<?php

namespace Tests\Feature\Database;

use App\Models\AuditEntry;
use App\Models\ChangeSnapshot;
use App\Models\DatabaseConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Die Migration verschlüsselt den Bestand; zurück liegt er wieder als JSON da.
 */
class EncryptChangeSnapshotsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // MySQL und MariaDB schliessen mit jeder Schemaänderung die Transaktion des Tests ab: danach neu aufbauen.
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function test_existing_rows_are_encrypted_and_restored(): void
    {
        $migration = require database_path('migrations/2026_12_22_200000_encrypt_change_snapshots.php');
        $migration->down();

        $user = User::factory()->create();
        $audit = AuditEntry::query()->create(['action' => 'data.change', 'user_id' => $user->id]);
        $id = DB::table('change_snapshots')->insertGetId([
            'audit_log_id' => $audit->id, 'user_id' => $user->id,
            'connection_id' => DatabaseConnection::factory()->for($user, 'owner')->create()->id,
            'schema' => 'main', 'target' => 'kunden', 'position' => 0, 'operation' => 'insert',
            'key' => '["1"]', 'before' => null, 'after' => '{"name":"Jürg Müller"}', 'expires_at' => now()->addDay(),
        ]);

        $migration->up();

        $this->assertStringNotContainsString('Müller', (string) DB::table('change_snapshots')->where('id', $id)->value('after'));
        $snapshot = ChangeSnapshot::query()->findOrFail($id);
        $this->assertSame([['1'], null, ['name' => 'Jürg Müller']], [$snapshot->key, $snapshot->before, $snapshot->after]);

        $migration->down();

        $this->assertSame(['name' => 'Jürg Müller'], json_decode((string) DB::table('change_snapshots')->where('id', $id)->value('after'), true));

        $migration->up();
    }
}
