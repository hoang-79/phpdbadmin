<?php

namespace Tests\Feature\Http\Controllers\Workspace;

use App\Connections\ConnectionFactory;
use App\Connections\ConnectionSettings;
use App\Enums\DatabaseDriver;
use App\Enums\TransferStatus;
use App\Jobs\RunExport;
use App\Models\AuditEntry;
use App\Models\DatabaseConnection;
use App\Models\Transfer;
use App\Models\User;
use App\Support\QueueHeartbeat;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TargetDatabases;
use Tests\Concerns\TransferSamples;
use Tests\TestCase;

/**
 * Seite «Export und Import» (Wireframe 11, E-01, E-06, B-07): Aufträge nur des eigenen Kontos, Export ohne Worker
 * mit Grenze, mit Worker in der Warteschlange, Download bis zur Frist, Abbrechen, Statistik nur mit Schreibrecht.
 */
class TransferControllerTest extends TestCase
{
    use LazilyRefreshDatabase;
    use TargetDatabases;
    use TransferSamples;

    private string $folder;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = storage_path('framework/testing/seite-'.getmypid());
        @mkdir($this->folder, 0777, true);
        config(['phpdbadmin.connections.sqlite_paths' => [$this->folder]]);
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->folder));

        parent::tearDown();
    }

    public function test_page_lists_only_own_transfers_and_presets_the_export_from_the_address(): void
    {
        $connection = $this->sqliteSamples();
        $own = Transfer::factory()->for($this->user)->for($connection, 'databaseConnection')->create();
        Transfer::factory()->for(User::factory()->create())->for($connection, 'databaseConnection')->create();
        Transfer::factory()->expired()->for($this->user)->for($connection, 'databaseConnection')->create();

        $this->actingAs($this->user)->get(route('workspace.transfers.index', [$connection, 'schema' => 'main', 'table' => 'kunden']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspace/transfers/Index')
                ->where('workspace.schema', 'main')
                ->where('preset.table', 'kunden')
                ->where('selected', 'kunden')
                ->has('transfers', 1)
                ->where('transfers.0.id', $own->id)
                ->where('mode.background', false)
                ->where('canWrite', true));
    }

    /** Aus dem Menü «Datenbank» (O-10): die ganze Datenbank vorgewählt; anderes als «schema» gilt nicht. */
    public function test_menu_database_presets_the_export_of_the_whole_database(): void
    {
        $connection = $this->sqliteSamples();

        $this->actingAs($this->user)->get(route('workspace.transfers.index', [$connection, 'schema' => 'main', 'scope' => 'schema']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('preset.scope', 'schema')->where('preset.table', null));
        $this->actingAs($this->user)->get(route('workspace.transfers.index', [$connection, 'schema' => 'main', 'scope' => 'alles']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('preset.scope', null));
    }

    public function test_guest_is_sent_to_login_and_foreign_connection_is_404(): void
    {
        $foreign = DatabaseConnection::factory()->sqlite($this->folder.'/x.sqlite')->create();

        $this->get(route('workspace.transfers.index', $foreign))->assertRedirect(route('login'));
        $this->actingAs($this->user)->get(route('workspace.transfers.index', $foreign))->assertNotFound();
    }

    public function test_export_without_worker_runs_in_the_request_and_offers_the_file(): void
    {
        Storage::fake(Transfer::DISK);
        // 23:30 UTC ist in Zürich schon der nächste Tag — der Dateiname folgt dem Konto.
        $this->travelTo(now()->setTimezone('UTC')->setTime(23, 30));
        $connection = $this->sqliteSamples();

        $this->actingAs($this->user)->post(route('workspace.transfers.export', $connection), [
            'format' => 'csv', 'scope' => 'table', 'schema' => 'main', 'table' => 'kunden',
            'delimiter' => 'comma', 'bom' => false, 'header' => true, 'binary' => 'skip',
        ])->assertRedirect(route('workspace.transfers.index', [$connection, 'schema' => 'main', 'table' => 'kunden']));

        $transfer = Transfer::query()->sole();
        $this->assertSame(TransferStatus::Done, $transfer->status);
        $this->assertFalse($transfer->in_background);
        $this->assertSame('kunden-'.now('Europe/Zurich')->format('Y-m-d').'.csv', $transfer->file_name);
        $this->assertNotSame(now('UTC')->format('Y-m-d'), now('Europe/Zurich')->format('Y-m-d'));

        // Bleibt im Protokoll, wenn Auftrag und Datei nach 24 Stunden weg sind.
        $entry = AuditEntry::query()->where('action', 'transfer.export')->sole();
        $this->assertSame([$this->user->id, $connection->id, $transfer->target, $transfer->rows], [$entry->user_id, $entry->connection_id, $entry->target, $entry->affected_rows]);
        $this->assertSame(['csv', $transfer->rows, $transfer->file_size], [$entry->context['format'] ?? null, $entry->context['rows'] ?? null, $entry->context['size'] ?? null]);
        $this->assertGreaterThan(0, $entry->affected_rows);

        $download = $this->get(route('workspace.transfers.download', [$connection, $transfer->id]))->assertOk();
        $this->assertStringContainsString('kunden-'.now('Europe/Zurich')->format('Y-m-d').'.csv', (string) $download->headers->get('content-disposition'));
        $this->assertStringStartsWith("id,name,notiz,betrag,wert,aktiv,erstellt,meta\r\n1,Jürg Müller,,", $download->streamedContent());
    }

    public function test_export_over_the_limit_without_worker_is_rejected_with_explanation(): void
    {
        config(['phpdbadmin.transfers.sync_max_rows' => 5]);
        $connection = $this->sqliteSamples();

        $this->actingAs($this->user)->post(route('workspace.transfers.export', $connection), [
            'format' => 'json', 'scope' => 'schema', 'schema' => 'main',
        ])->assertSessionHasErrors(['scope' => 'Ohne Hintergrund-Worker exportiert phpdbadmin höchstens 5 Zeilen in einer Anfrage; die Auswahl hat etwa 27. Richten Sie einen Worker ein (php artisan queue:work) oder wählen Sie weniger.']);

        $this->assertSame(0, Transfer::query()->count());
    }

    public function test_export_with_worker_is_queued(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake([RunExport::class]);
        app(QueueHeartbeat::class)->beat();
        $connection = $this->sqliteSamples();

        $this->actingAs($this->user)->post(route('workspace.transfers.export', $connection), [
            'format' => 'sql', 'scope' => 'schema', 'schema' => 'main', 'content' => 'both',
        ])->assertRedirect();

        $transfer = Transfer::query()->sole();
        $this->assertSame(TransferStatus::Queued, $transfer->status);
        $this->assertTrue($transfer->in_background);
        Queue::assertPushed(RunExport::class, fn (RunExport $job): bool => $job->transferId === $transfer->id);
    }

    public function test_csv_of_a_whole_database_is_refused(): void
    {
        $connection = $this->sqliteSamples();

        $this->actingAs($this->user)->post(route('workspace.transfers.export', $connection), [
            'format' => 'csv', 'scope' => 'schema', 'schema' => 'main',
        ])->assertSessionHasErrors(['scope' => 'CSV gibt es nur für eine Tabelle — für eine ganze Datenbank wählen Sie JSON oder SQL.']);
    }

    public function test_excel_export_of_a_whole_database_downloads_as_workbook(): void
    {
        Storage::fake(Transfer::DISK);
        $connection = $this->sqliteSamples();

        $this->actingAs($this->user)->post(route('workspace.transfers.export', $connection), [
            'format' => 'xlsx', 'scope' => 'schema', 'schema' => 'main', 'binary' => 'skip',
        ])->assertRedirect();

        $transfer = Transfer::query()->sole();
        $this->assertSame(TransferStatus::Done, $transfer->status);
        $this->assertSame('main-'.now()->format('Y-m-d').'.xlsx', $transfer->file_name);

        $download = $this->get(route('workspace.transfers.download', [$connection, $transfer->id]))->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $download->headers->get('content-type'));
        $this->assertStringStartsWith("PK\x03\x04", $download->streamedContent());
    }

    /** Mengenbremse: Wer ein Konto übernimmt, soll nicht beliebig viele Exporte abziehen. */
    public function test_exports_are_limited_per_account(): void
    {
        Storage::fake(Transfer::DISK);
        config(['phpdbadmin.limits.transfers_per_hour' => 2]);
        $connection = $this->sqliteSamples();
        $export = ['format' => 'csv', 'scope' => 'table', 'schema' => 'main', 'table' => 'kunden', 'delimiter' => 'comma', 'binary' => 'skip'];

        $this->actingAs($this->user);
        $this->post(route('workspace.transfers.export', $connection), $export)->assertSessionHasNoErrors();
        $this->post(route('workspace.transfers.export', $connection), $export)->assertSessionHasNoErrors();
        $this->from(route('workspace.transfers.index', $connection))
            ->post(route('workspace.transfers.export', $connection), $export)
            ->assertRedirect(route('workspace.transfers.index', $connection))
            ->assertSessionHasErrors(['scope' => 'Zu viele Exporte und Sicherungen in kurzer Zeit. In 60 Minuten geht es weiter.']);
        $this->assertSame(2, Transfer::query()->count());

        // Ein anderes Konto zählt für sich.
        $other = User::factory()->create();
        $own = DatabaseConnection::factory()->for($other, 'owner')->sqlite((string) $connection->sqlite_path)->create();
        $this->actingAs($other)->post(route('workspace.transfers.export', $own), $export)->assertSessionHasNoErrors();
        $this->assertSame(3, Transfer::query()->count());
    }

    public function test_exports_are_limited_per_day_as_well(): void
    {
        Storage::fake(Transfer::DISK);
        config(['phpdbadmin.limits.transfers_per_hour' => 1, 'phpdbadmin.limits.transfers_per_day' => 2]);
        $connection = $this->sqliteSamples();
        $export = ['format' => 'csv', 'scope' => 'table', 'schema' => 'main', 'table' => 'kunden', 'delimiter' => 'comma', 'binary' => 'skip'];
        $this->actingAs($this->user);

        $this->post(route('workspace.transfers.export', $connection), $export)->assertSessionHasNoErrors();
        $this->travel(61)->minutes();
        $this->post(route('workspace.transfers.export', $connection), $export)->assertSessionHasNoErrors();
        $this->travel(61)->minutes();
        $this->post(route('workspace.transfers.export', $connection), $export)->assertSessionHasErrors('scope');
        $this->assertSame(2, Transfer::query()->count());
    }

    public function test_limit_of_zero_switches_the_brake_off(): void
    {
        Storage::fake(Transfer::DISK);
        config(['phpdbadmin.limits.transfers_per_hour' => 0, 'phpdbadmin.limits.transfers_per_day' => 0]);
        $connection = $this->sqliteSamples();
        $this->actingAs($this->user);

        foreach (range(1, 3) as $_) {
            $this->post(route('workspace.transfers.export', $connection), [
                'format' => 'csv', 'scope' => 'table', 'schema' => 'main', 'table' => 'kunden', 'delimiter' => 'comma', 'binary' => 'skip',
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(3, Transfer::query()->count());
    }

    public function test_backup_formats_are_not_offered_as_export(): void
    {
        $connection = $this->sqliteSamples();

        $this->actingAs($this->user)->post(route('workspace.transfers.export', $connection), [
            'format' => 'pgdump', 'scope' => 'schema', 'schema' => 'main',
        ])->assertSessionHasErrors('format');

        $this->assertSame(0, Transfer::query()->count());
    }

    public function test_download_is_404_for_another_account_and_after_the_deadline(): void
    {
        Storage::fake(Transfer::DISK);
        $connection = $this->sqliteSamples();
        $other = Transfer::factory()->for(User::factory()->create())->for($connection, 'databaseConnection')->finished('transfers/a/orders.csv')->create();
        $expired = Transfer::factory()->for($this->user)->for($connection, 'databaseConnection')->finished('transfers/b/orders.csv')->expired()->create();
        Storage::disk(Transfer::DISK)->put('transfers/a/orders.csv', 'x');
        Storage::disk(Transfer::DISK)->put('transfers/b/orders.csv', 'x');

        $this->actingAs($this->user)->get(route('workspace.transfers.download', [$connection, $other->id]))->assertNotFound();
        $this->actingAs($this->user)->get(route('workspace.transfers.download', [$connection, $expired->id]))->assertNotFound();
    }

    public function test_status_returns_own_transfers_for_polling(): void
    {
        $connection = $this->sqliteSamples();
        $running = Transfer::factory()->for($this->user)->for($connection, 'databaseConnection')->create(['status' => TransferStatus::Running, 'progress' => 40, 'rows' => 4000, 'total_rows' => 10000]);

        $this->actingAs($this->user)->getJson(route('workspace.transfers.status', $connection))
            ->assertOk()
            ->assertJsonCount(1, 'transfers')
            ->assertJsonPath('transfers.0.id', $running->id)
            ->assertJsonPath('transfers.0.active', true)
            ->assertJsonPath('transfers.0.progress', 40)
            ->assertJsonPath('transfers.0.cancelUrl', route('workspace.transfers.cancel', [$connection, $running->id]));
    }

    public function test_cancel_stops_own_running_transfer_and_not_foreign_ones(): void
    {
        $connection = $this->sqliteSamples();
        $own = Transfer::factory()->for($this->user)->for($connection, 'databaseConnection')->create(['status' => TransferStatus::Running]);
        $foreign = Transfer::factory()->for(User::factory()->create())->for($connection, 'databaseConnection')->create(['status' => TransferStatus::Running]);

        $this->actingAs($this->user)->post(route('workspace.transfers.cancel', [$connection, $own->id]))->assertRedirect();
        $this->actingAs($this->user)->post(route('workspace.transfers.cancel', [$connection, $foreign->id]))->assertNotFound();

        $this->assertSame(TransferStatus::Cancelled, $own->refresh()->status);
        $this->assertSame(TransferStatus::Running, $foreign->refresh()->status);
    }

    public function test_statistics_on_button_press_runs_analyze_and_is_logged(): void
    {
        $connection = $this->sqliteSamples();

        $this->actingAs($this->user)->post(route('workspace.transfers.analyze', $connection), ['schema' => 'main', 'table' => 'kunden'])
            ->assertRedirect()
            ->assertInertiaFlash('toast.message', 'Statistik von «kunden» aktualisiert.');

        $stat = app(ConnectionFactory::class)->make($this->sqliteSettings())->selectOne("select stat from sqlite_stat1 where tbl = 'kunden'");
        $this->assertNotNull($stat);
        $entry = AuditEntry::query()->sole();
        $this->assertSame('data.analyze', $entry->action);
        $this->assertSame('main.kunden', $entry->target);
    }

    public function test_statistics_on_a_read_only_connection_is_forbidden(): void
    {
        $connection = $this->sqliteSamples(['read_only' => true]);

        $this->actingAs($this->user)->post(route('workspace.transfers.analyze', $connection), ['schema' => 'main', 'table' => 'kunden'])->assertForbidden();
        $this->assertSame(0, AuditEntry::query()->count());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function sqliteSamples(array $attributes = []): DatabaseConnection
    {
        $settings = $this->sqliteSettings();
        $this->createTransferSamples(app(ConnectionFactory::class)->make($settings), DatabaseDriver::Sqlite);

        return $this->savedConnection($settings, $this->user, $attributes);
    }

    private function sqliteSettings(): ConnectionSettings
    {
        $file = $this->folder.'/seite.sqlite';

        if (! is_file($file)) {
            touch($file);
        }

        return new ConnectionSettings(DatabaseDriver::Sqlite, sqlitePath: $file);
    }
}
