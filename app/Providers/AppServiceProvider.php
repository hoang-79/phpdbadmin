<?php

namespace App\Providers;

use App\Connections\HostPolicy;
use App\Connections\SshTunnels;
use App\Connections\TargetConnections;
use App\Models\DatabaseConnection;
use App\Models\User;
use App\Support\QueueHeartbeat;
use App\Support\SourceLocaleTranslator;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobPopping;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Deutsch ist die Quellsprache: Mehrzahl auf Deutsch bleibt Deutsch (SourceLocaleTranslator).
        $this->app->extend('translator', function (Translator $translator): SourceLocaleTranslator {
            $source = new SourceLocaleTranslator($translator->getLoader(), $translator->getLocale());
            $source->setFallback($translator->getFallback());

            return $source;
        });

        // Je Auflösung neu aus der Konfiguration, damit Änderungen (und Tests) sofort gelten.
        $this->app->bind(HostPolicy::class, fn (): HostPolicy => HostPolicy::fromConfig());

        // Eine Sammlung offener Zielverbindungen je Anfrage; am Ende der Anfrage freigegeben.
        $this->app->scoped(TargetConnections::class);

        // Ein Worker-Prozess hält sein Lebenszeichen über alle Aufträge hinweg (Drosselung im Objekt).
        $this->app->singleton(QueueHeartbeat::class);
        $this->app->terminating(fn () => $this->app->resolved(TargetConnections::class)
            ? $this->app->make(TargetConnections::class)->releaseAll()
            : null);

        // SSH-Tunnel der Anfrage (V-08): mit ihren Verbindungen freigegeben, am Ende der Anfrage alle übrigen beendet.
        $this->app->scoped(SshTunnels::class);
        $this->app->terminating(fn () => $this->app->resolved(SshTunnels::class)
            ? $this->app->make(SshTunnels::class)->closeAll()
            : null);
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->bindConnections();

        // Lebenszeichen des Workers (B-07): ohne Worker laufen Aufträge in der Anfrage statt ewig zu warten.
        Event::listen([JobPopping::class, JobProcessing::class], fn () => $this->app->make(QueueHeartbeat::class)->beat());

        // Verwaltung (Wireframe 14): Konten, Einladungen, Rechte und Protokoll — nur für Administratoren (A-07).
        Gate::define('administrate', fn (User $user): bool => $user->isAdmin());

        // «Verbindung testen» baut echte Verbindungen auf: je Konto höchstens zwanzig je Minute.
        RateLimiter::for('connection-test', fn (Request $request): Limit => Limit::perMinute(20)
            ->by('connection-test:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // KI-Hilfe (Q-08): kostet das Konto Geld — je Konto höchstens zehn Anfragen je Minute.
        RateLimiter::for('ai-assist', fn (Request $request): Limit => Limit::perMinute(10)
            ->by('ai-assist:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Einladungen verschicken Mails: je Konto höchstens zwanzig je Stunde.
        RateLimiter::for('invitations', fn (Request $request): Limit => Limit::perHour(20)
            ->by('invitations:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        $this->limitDataAccess();
    }

    /**
     * Mengenbremse je Konto (config/phpdbadmin.php, `limits`): gestartete Exporte und Sicherungen, Abrufe von Zeilen.
     */
    protected function limitDataAccess(): void
    {
        RateLimiter::for('transfers', function (Request $request): array {
            $account = 'transfers:'.($request->user()?->getAuthIdentifier() ?? $request->ip());
            $limits = [];

            foreach (['transfers_per_hour' => 3600, 'transfers_per_day' => 86400] as $key => $seconds) {
                $max = (int) config('phpdbadmin.limits.'.$key);

                if ($max > 0) {
                    $limits[] = (new Limit($account.':'.$seconds, $max, $seconds))->response($this->tooManyTransfers(...));
                }
            }

            return $limits;
        });

        RateLimiter::for('workspace-read', function (Request $request): Limit {
            $max = (int) config('phpdbadmin.limits.reads_per_minute');

            return $max > 0
                ? Limit::perMinute($max)
                    ->by('workspace-read:'.($request->user()?->getAuthIdentifier() ?? $request->ip()))
                    ->response($this->tooManyReads(...))
                : Limit::none();
        });
    }

    /**
     * @param  array<string, int|string>  $headers
     */
    private function tooManyTransfers(Request $request, array $headers): RedirectResponse
    {
        // Das Feld, unter dem die Seite den Fehler zeigt: «Umfang» beim Export, «Datenbank» bei der Sicherung.
        return back()->withErrors([$request->routeIs('workspace.transfers.export') ? 'scope' : 'database' => __(
            'Zu viele Exporte und Sicherungen in kurzer Zeit. In :minutes Minuten geht es weiter.',
            ['minutes' => (int) ceil((int) ($headers['Retry-After'] ?? 60) / 60)],
        )]);
    }

    /**
     * @param  array<string, int|string>  $headers
     */
    private function tooManyReads(Request $request, array $headers): JsonResponse
    {
        $message = __('Zu viele Abrufe in kurzer Zeit. In :seconds Sekunden geht es weiter.', ['seconds' => (int) ($headers['Retry-After'] ?? 60)]);

        // Eine Seite (Raster, Suche) zeigt die übliche Fehlerseite; zurückleiten könnte im Kreis führen.
        abort_unless($request->expectsJson(), 429, $message, $headers);

        return response()->json(['reason' => 'throttled', 'message' => $message], 429, $headers);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );
    }

    /**
     * {connection} in Adressen: nur, was das angemeldete Konto sehen darf. Eine fremde Verbindung gibt es für dieses
     * Konto nicht — 404 statt 403, damit niemand fremde Kennungen erraten kann (T-16).
     */
    protected function bindConnections(): void
    {
        Route::bind('connection', function (string $value): DatabaseConnection {
            $user = auth()->user();

            if (! $user instanceof User) {
                throw (new ModelNotFoundException)->setModel(DatabaseConnection::class, [$value]);
            }

            return DatabaseConnection::query()->visibleTo($user)->findOrFail($value);
        });
    }
}
