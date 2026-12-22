<?php

namespace Tests\Feature\Http\Middleware;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Passkey-Pflicht: Ohne Passkey führt jeder Weg ins Onboarding; ab Werk ist sie aus.
 */
class EnsurePasskeyIsRegisteredTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_without_the_setting_nothing_changes(): void
    {
        $this->actingAs(User::factory()->create())->get(route('help'))->assertOk();
    }

    public function test_account_without_passkey_reaches_only_what_creates_one(): void
    {
        config(['phpdbadmin.login.require_passkey' => true]);
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('home'))->assertRedirect(route('onboarding'));
        $this->get(route('help'))->assertRedirect(route('onboarding'))->assertSessionHas('url.intended', route('help'));
        $this->getJson(route('help'))->assertForbidden();
        $this->delete(route('account.sessions.destroy-others'))->assertStatus(303)->assertRedirect(route('onboarding'));

        $this->get(route('onboarding'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('required', true)->where('canRegister', true));
        $this->get(route('password.confirm'))->assertOk();
        $this->getJson(route('passkey.registration-options'))->assertOk();
        $this->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_account_with_passkey_works_as_before(): void
    {
        config(['phpdbadmin.login.require_passkey' => true]);
        $user = User::factory()->create();
        $user->passkeys()->create(['name' => 'MacBook', 'credential_id' => 'abc', 'credential' => ['test' => true]]);

        $this->actingAs($user)->get(route('help'))->assertOk();
    }
}
