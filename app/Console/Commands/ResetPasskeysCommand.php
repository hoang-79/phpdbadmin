<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit\AuditLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Passkey verloren: entfernt alle Passkeys eines Kontos und beendet seine Sitzungen. Danach meldet sich die Person mit
 * einem Code per Mail an und legt einen neuen an. Nur auf der Konsole, damit eine übernommene Sitzung das nicht kann.
 */
#[Signature('phpdbadmin:reset-passkeys {email : E-Mail-Adresse des Kontos} {--force : ohne Rückfrage}')]
#[Description('Verlorene Passkeys eines Kontos entfernen und seine Sitzungen beenden')]
class ResetPasskeysCommand extends Command
{
    public function handle(AuditLog $audit): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error('Für '.$email.' gibt es kein Konto.');

            return self::FAILURE;
        }

        $count = $user->passkeys()->count();

        if ($count === 0) {
            $this->components->info($email.' hat keinen Passkey.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->components->confirm($count.' Passkey(s) von '.$email.' entfernen und alle Sitzungen beenden?')) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $email, $count, $audit): void {
            $user->passkeys()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $audit->record('passkey.reset', null, $email, ['count' => $count]);
        });

        $this->components->info('Passkeys von '.$email.' entfernt. Die Anmeldung geht jetzt mit einem Code per Mail.');

        return self::SUCCESS;
    }
}
