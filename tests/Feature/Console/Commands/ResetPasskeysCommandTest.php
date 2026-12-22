<?php

namespace Tests\Feature\Console\Commands;

use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Verlorener Passkey: nur das genannte Konto, mit Protokolleintrag und beendeten Sitzungen.
 */
class ResetPasskeysCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_removes_passkeys_and_sessions_of_the_named_account_only(): void
    {
        [$user, $other] = [$this->userWithPasskey('nina@example.com', 'a'), $this->userWithPasskey('urs@example.com', 'b')];

        $this->artisan('phpdbadmin:reset-passkeys', ['email' => 'Nina@example.com', '--force' => true])->assertSuccessful();

        $this->assertSame([0, 1], [$user->passkeys()->count(), $other->passkeys()->count()]);
        $this->assertSame([$other->id], DB::table('sessions')->pluck('user_id')->map(fn (mixed $id): int => (int) $id)->all());
        $entry = AuditEntry::query()->where('action', 'passkey.reset')->sole();
        $this->assertSame(['nina@example.com', ['count' => 1]], [$entry->target, $entry->context]);
    }

    public function test_asks_first_and_changes_nothing_on_no(): void
    {
        $user = $this->userWithPasskey('nina@example.com', 'a');

        $this->artisan('phpdbadmin:reset-passkeys', ['email' => 'nina@example.com'])
            ->expectsConfirmation('1 Passkey(s) von nina@example.com entfernen und alle Sitzungen beenden?', 'no')
            ->assertFailed();

        $this->assertSame(1, $user->passkeys()->count());
    }

    public function test_unknown_address_fails(): void
    {
        $this->artisan('phpdbadmin:reset-passkeys', ['email' => 'niemand@example.com'])->assertFailed();
    }

    private function userWithPasskey(string $email, string $credential): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->passkeys()->create(['name' => 'MacBook', 'credential_id' => $credential, 'credential' => ['test' => true]]);
        DB::table('sessions')->insert(['id' => $credential, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        return $user;
    }
}
