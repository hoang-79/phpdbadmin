<?php

use App\Enums\ObjectKind;
use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\AiKeyController;
use App\Http\Controllers\Account\LocaleController;
use App\Http\Controllers\Account\OnboardingController;
use App\Http\Controllers\Account\SchemaOverviewPreferenceController;
use App\Http\Controllers\Account\SessionController;
use App\Http\Controllers\Admin\AccountController as AdminAccountController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\InvitationController as AdminInvitationController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\CompareController;
use App\Http\Controllers\Connections\ConnectionController;
use App\Http\Controllers\Connections\FavoriteController;
use App\Http\Controllers\Connections\SharingController;
use App\Http\Controllers\Connections\SshHostKeyController;
use App\Http\Controllers\Connections\TestConnectionController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\PaletteController;
use App\Http\Controllers\Workspace\BackupController;
use App\Http\Controllers\Workspace\ConnectionPasswordController;
use App\Http\Controllers\Workspace\DefinitionController;
use App\Http\Controllers\Workspace\DiagramController;
use App\Http\Controllers\Workspace\ExplainController;
use App\Http\Controllers\Workspace\ImportController;
use App\Http\Controllers\Workspace\MigrationController;
use App\Http\Controllers\Workspace\ObjectController;
use App\Http\Controllers\Workspace\RowChangeController;
use App\Http\Controllers\Workspace\Schema;
use App\Http\Controllers\Workspace\SearchController;
use App\Http\Controllers\Workspace\SearchReplaceController;
use App\Http\Controllers\Workspace\Server;
use App\Http\Controllers\Workspace\SqlAssistController;
use App\Http\Controllers\Workspace\SqlController;
use App\Http\Controllers\Workspace\TransferController;
use App\Http\Controllers\Workspace\WorkspaceController;
use App\Http\Controllers\Workspace\WriteUnlockController;
use App\Services\Update\AppUpdater;
use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';

Route::middleware('auth')->group(function () {
    // Kein Dashboard (A-04): die Startseite ist die Verbindungsübersicht.
    Route::get('/', [ConnectionController::class, 'index'])->name('home');

    // Zielverbindungen (V-01 bis V-05). {connection} löst nur sichtbare Verbindungen auf (AppServiceProvider).
    Route::post('connections/test', TestConnectionController::class)->middleware('throttle:connection-test')->name('connections.test');
    Route::resource('connections', ConnectionController::class)->except(['index', 'show']);

    // Teilen (V-09): nur Administratoren — die Policy antwortet 403, eine fremde persönliche Verbindung bleibt 404.
    Route::get('connections/{connection}/sharing', [SharingController::class, 'show'])->name('connections.sharing.show');
    Route::put('connections/{connection}/sharing', [SharingController::class, 'update'])->name('connections.sharing.update');

    // SSH-Tunnel (V-08): gespeicherten Host-Schlüssel vergessen, nur mit «verwalten».
    Route::delete('connections/{connection}/ssh-host-key', SshHostKeyController::class)->name('connections.ssh-host-key.destroy');

    // Favorit je Konto (V-06).
    Route::put('connections/{connection}/favorite', FavoriteController::class)->name('connections.favorite');

    // Kurze Hilfe (N-05).
    Route::get('help', HelpController::class)->name('help');

    // Nach der ersten Anmeldung ohne Passkey: gleich einen anlegen.
    Route::get('welcome', [OnboardingController::class, 'show'])->name('onboarding');

    // Arbeitsbildschirm (Wireframe 05): Verbindung → Schema (bei MySQL/MariaDB eine Datenbank) → Objekt.
    Route::prefix('c/{connection}')->group(function () {
        Route::get('/', [WorkspaceController::class, 'show'])->name('workspace');
        Route::get('password', [ConnectionPasswordController::class, 'show'])->name('workspace.password');
        Route::post('password', [ConnectionPasswordController::class, 'store'])->middleware('throttle:connection-test')->name('workspace.password.store');
        Route::get('s/{schema}', [WorkspaceController::class, 'schema'])->where('schema', '[^/]+')->name('workspace.schema');

        // Schreibschutz auf Zeit aufheben (V-11).
        Route::post('unlock', [WriteUnlockController::class, 'store'])->name('workspace.unlock');
        Route::delete('unlock', [WriteUnlockController::class, 'destroy'])->name('workspace.unlock.destroy');

        // SQL-Editor (Q-01 bis Q-04, Q-07, Q-09).
        Route::get('sql', [SqlController::class, 'show'])->name('workspace.sql');
        Route::post('sql/run', [SqlController::class, 'run'])->middleware('throttle:workspace-read')->name('workspace.sql.run');
        Route::post('sql/cancel', [SqlController::class, 'cancel'])->name('workspace.sql.cancel');
        // EXPLAIN als Baum mit Hinweisen (Q-06).
        Route::post('sql/explain', [ExplainController::class, 'explain'])->name('workspace.sql.explain');
        Route::get('sql/history', [SqlController::class, 'searchHistory'])->name('workspace.sql.history');
        Route::post('sql/saved', [SqlController::class, 'save'])->name('workspace.sql.saved.store');
        Route::delete('sql/saved/{query}', [SqlController::class, 'forget'])->name('workspace.sql.saved.destroy');
        // SQL-Hilfe mit KI (Q-08): nur eingeschaltet, nur mit eigenem Schlüssel.
        Route::post('sql/assist', SqlAssistController::class)->middleware('throttle:ai-assist')->name('workspace.sql.assist');
        Route::prefix('s/{schema}/o/{object}')->where(['schema' => '[^/]+', 'object' => '[^/]+'])->group(function () {
            Route::get('/', [ObjectController::class, 'data'])->middleware('throttle:workspace-read')->name('workspace.object');
            Route::get('structure', [ObjectController::class, 'structure'])->name('workspace.object.structure');
            // Laravel-Migration aus der Tabelle (S-09).
            Route::get('migration', MigrationController::class)->name('workspace.object.migration');
            Route::get('rows', [ObjectController::class, 'rows'])->middleware('throttle:workspace-read')->name('workspace.object.rows');
            Route::get('count', [ObjectController::class, 'count'])->name('workspace.object.count');
            Route::get('row', [ObjectController::class, 'row'])->middleware('throttle:workspace-read')->name('workspace.object.row');
            Route::put('view', [ObjectController::class, 'saveView'])->name('workspace.object.view');
            Route::get('copy', [RowChangeController::class, 'copy'])->middleware('throttle:workspace-read')->name('workspace.object.copy');
            Route::post('changes/preview', [RowChangeController::class, 'preview'])->name('workspace.object.changes.preview');
            Route::post('changes', [RowChangeController::class, 'apply'])->name('workspace.object.changes');
            Route::post('changes/{audit}/undo', [RowChangeController::class, 'undo'])->whereNumber('audit')->name('workspace.object.changes.undo');

            // Tabelle ändern (S-03), umbenennen, kopieren, leeren, löschen (S-04).
            Route::get('alter', [Schema\TableAlterController::class, 'edit'])->name('workspace.object.alter');
            Route::post('alter/preview', [Schema\TableAlterController::class, 'preview'])->name('workspace.object.alter.preview');
            Route::post('alter', [Schema\TableAlterController::class, 'update'])->name('workspace.object.alter.apply');
            Route::post('actions/preview', [Schema\TableActionController::class, 'preview'])->name('workspace.object.actions.preview');
            Route::post('actions', [Schema\TableActionController::class, 'apply'])->name('workspace.object.actions.apply');
            Route::get('options', [Schema\TableActionController::class, 'options'])->name('workspace.object.options');

            // Suchen und Ersetzen (D-08): Vorschau, dann in einer Transaktion; Rückgängig wie beim Bearbeiten.
            Route::post('replace/preview', [SearchReplaceController::class, 'preview'])->name('workspace.object.replace.preview');
            Route::post('replace', [SearchReplaceController::class, 'apply'])->name('workspace.object.replace');
        });

        // Tabelle anlegen (S-02); Datenbank bzw. Schema anlegen und löschen (S-05). Nur mit «schreiben», ohne Schreibschutz.
        Route::prefix('s/{schema}')->where(['schema' => '[^/]+'])->group(function () {
            Route::get('new-table', [Schema\TableCreateController::class, 'create'])->name('workspace.table.create');
            Route::post('new-table/preview', [Schema\TableCreateController::class, 'preview'])->name('workspace.table.preview');
            Route::post('new-table', [Schema\TableCreateController::class, 'store'])->name('workspace.table.store');
        });
        Route::get('schemas/sqlite-folders', [Schema\SchemaController::class, 'folders'])->name('workspace.schemas.folders');
        Route::get('schemas/options', [Schema\SchemaController::class, 'options'])->name('workspace.schemas.options');
        Route::post('schemas/preview', [Schema\SchemaController::class, 'preview'])->name('workspace.schemas.preview');
        Route::post('schemas', [Schema\SchemaController::class, 'apply'])->name('workspace.schemas.apply');

        // Objekte neben den Tabellen (S-06): Sichten, Routinen, Trigger, Ereignisse, Sequenzen, Typen — ansehen mit
        // Zugang, anlegen, ändern und löschen mit «schreiben», Vorschau zuerst.
        Route::prefix('s/{schema}/x/{kind}')->where(['schema' => '[^/]+', 'kind' => ObjectKind::pattern()])->group(function () {
            Route::get('/', [DefinitionController::class, 'create'])->name('workspace.definition.create');
            Route::post('preview', [DefinitionController::class, 'preview'])->name('workspace.definition.preview');
            Route::post('/', [DefinitionController::class, 'apply'])->name('workspace.definition.apply');
            Route::get('{name}', [DefinitionController::class, 'detail'])->where('name', '[^/]+')->name('workspace.definition');
        });

        // Beziehungsdiagramm eines Schemas (S-07): ansehen und als SVG herunterladen.
        Route::get('s/{schema}/diagram', [DiagramController::class, 'diagram'])->where('schema', '[^/]+')->name('workspace.diagram');
        Route::post('s/{schema}/diagram/svg', [DiagramController::class, 'svg'])->where('schema', '[^/]+')->name('workspace.diagram.svg');

        // Suche über ein ganzes Schema (D-08), nur lesen.
        Route::get('search', [SearchController::class, 'index'])->middleware('throttle:workspace-read')->name('workspace.search');

        // Server-Verwaltung (W-01 bis W-05): ansehen mit Zugang, ändern nur mit «verwalten» und ohne Schreibschutz.
        Route::get('server', Server\OverviewController::class)->name('workspace.server');
        Route::get('server/processes', [Server\ProcessController::class, 'index'])->name('workspace.server.processes');
        Route::post('server/processes/{process}/end', [Server\ProcessController::class, 'end'])->where('process', '[1-9][0-9]{0,17}')->name('workspace.server.processes.end');
        Route::get('server/variables', Server\VariableController::class)->name('workspace.server.variables');
        Route::get('server/accounts', [Server\AccountController::class, 'index'])->name('workspace.server.accounts');
        Route::post('server/accounts/preview', [Server\AccountController::class, 'preview'])->name('workspace.server.accounts.preview');
        Route::post('server/accounts', [Server\AccountController::class, 'apply'])->name('workspace.server.accounts.apply');
        Route::get('server/maintenance', [Server\MaintenanceController::class, 'index'])->name('workspace.server.maintenance');
        Route::post('server/maintenance/preview', [Server\MaintenanceController::class, 'preview'])->name('workspace.server.maintenance.preview');
        Route::post('server/maintenance', [Server\MaintenanceController::class, 'run'])->name('workspace.server.maintenance.run');

        // Export und Import (E-01, E-02, E-06, B-07, Wireframe 11). Aufträge sieht nur das eigene Konto.
        Route::prefix('transfers')->name('workspace.transfers.')->group(function () {
            Route::get('/', [TransferController::class, 'index'])->name('index');
            Route::get('status', [TransferController::class, 'status'])->name('status');
            Route::post('export', [TransferController::class, 'export'])->middleware('throttle:transfers')->name('export');
            Route::post('analyze', [TransferController::class, 'analyze'])->name('analyze');
            // Sicherung und Wiederherstellung über die Werkzeuge des Servers (E-03).
            Route::get('backup', [BackupController::class, 'index'])->name('backup');
            Route::post('backup', [BackupController::class, 'store'])->middleware('throttle:transfers')->name('backup.store');
            Route::post('restore', [BackupController::class, 'restore'])->name('restore');
            Route::post('import', [ImportController::class, 'store'])->name('import');
            Route::get('{transfer}', [ImportController::class, 'edit'])->whereUlid('transfer')->name('edit');
            Route::patch('{transfer}', [ImportController::class, 'update'])->whereUlid('transfer')->name('update');
            Route::post('{transfer}/run', [ImportController::class, 'run'])->whereUlid('transfer')->name('run');
            Route::post('{transfer}/cancel', [TransferController::class, 'cancel'])->whereUlid('transfer')->name('cancel');
            Route::get('{transfer}/download', [TransferController::class, 'download'])->whereUlid('transfer')->name('download');
        });
    });

    // Schemavergleich (S-08): zwei Verbindungen, die das Konto sieht; ausgeführt wird nichts.
    Route::get('compare', CompareController::class)->name('compare');

    // Befehlspalette ⌘K (O-02): Suchquelle für das Wechseln der Verbindung.
    Route::get('palette', PaletteController::class)->name('palette');
    // Verwaltung (Wireframe 14): Konten, Einladungen, Rechte, Protokoll, Aktualisierung — nur Administratoren (403 für alle anderen).
    Route::middleware('can:administrate')->prefix('admin')->name('admin.')->group(function () {
        Route::get('accounts', [AdminAccountController::class, 'index'])->name('accounts.index');
        Route::get('accounts/{account}', [AdminAccountController::class, 'show'])->name('accounts.show');
        Route::patch('accounts/{account}', [AdminAccountController::class, 'update'])->name('accounts.update');
        Route::put('accounts/{account}/role', [AdminAccountController::class, 'updateRole'])->name('accounts.role');
        Route::put('accounts/{account}/status', [AdminAccountController::class, 'updateStatus'])->name('accounts.status');
        Route::put('accounts/{account}/permissions', [AdminAccountController::class, 'updatePermissions'])->name('accounts.permissions');
        Route::delete('accounts/{account}', [AdminAccountController::class, 'destroy'])->name('accounts.destroy');

        Route::get('invitations', [AdminInvitationController::class, 'index'])->name('invitations.index');
        Route::post('invitations', [AdminInvitationController::class, 'store'])->middleware('throttle:invitations')->name('invitations.store');
        Route::post('invitations/{invitation}/resend', [AdminInvitationController::class, 'resend'])->middleware('throttle:invitations')->name('invitations.resend');
        Route::delete('invitations/{invitation}', [AdminInvitationController::class, 'destroy'])->name('invitations.destroy');

        // Protokoll (B-04): Filter, Seiten, Export als CSV.
        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('audit/export', [AuditController::class, 'export'])->name('audit.export');

        // Aktualisieren über die Oberfläche (B-09). «finish» führt der Code der neuen Version aus — die Adresse bleibt.
        Route::get('update', [UpdateController::class, 'index'])->name('update.index');
        Route::post('update/check', [UpdateController::class, 'check'])->middleware('throttle:6,1')->name('update.check');
        Route::post('update/{step}', [UpdateController::class, 'step'])->whereIn('step', AppUpdater::STEPS)->name('update.step');
    });

    // Kein Profil (A-05): das Konto zeigt Sicherheit und Darstellung.
    Route::get('account', [AccountController::class, 'show'])->name('account');
    Route::put('account/locale', LocaleController::class)->name('account.locale');
    // Einstellungen der Schema-Übersicht (Ansicht, Sortierung, Seiten, Filter) — automatisch gespeichert.
    Route::put('account/preferences/schema-overview', SchemaOverviewPreferenceController::class)->name('account.preferences.schema-overview');
    // Eigener Schlüssel für die KI-Hilfe (Q-08).
    Route::put('account/ai-key', [AiKeyController::class, 'update'])->name('account.ai-key.update');
    Route::delete('account/ai-key', [AiKeyController::class, 'destroy'])->name('account.ai-key.destroy');

    // Aktive Sitzungen beenden (A-08).
    Route::delete('account/sessions', [SessionController::class, 'destroyOthers'])->name('account.sessions.destroy-others');
    Route::delete('account/sessions/{session}', [SessionController::class, 'destroy'])->where('session', '[0-9a-f]{32}')->name('account.sessions.destroy');
});
