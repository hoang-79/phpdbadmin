<?php

namespace Tests\Feature\Http\Middleware;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

/**
 * Zugriff nur aus eingetragenen Netzen; hinter einem Proxy zählt die Adresse der Person, aber nur, wenn dem Proxy
 * vertraut wird.
 */
class RestrictToAllowedNetworksTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create();
    }

    public function test_without_the_setting_every_address_gets_in(): void
    {
        $this->from198()->get(route('login'))->assertOk();
    }

    public function test_only_listed_addresses_and_networks_get_in(): void
    {
        config(['phpdbadmin.access.allowed_ips' => ['203.0.113.7', '10.8.0.0/24', '2001:db8::/32']]);

        foreach (['203.0.113.7', '10.8.0.99', '2001:db8::1'] as $allowed) {
            $this->withServerVariables(['REMOTE_ADDR' => $allowed])->get(route('login'))->assertOk();
        }

        $this->from198()->get(route('login'))->assertForbidden();
        $this->from198()->post(route('login.code'), ['email' => 'nina@example.com'])->assertForbidden();
        $this->from198()->get('/up')->assertOk();
    }

    public function test_forwarded_address_counts_only_behind_a_trusted_proxy(): void
    {
        config(['phpdbadmin.access.allowed_ips' => ['203.0.113.7']]);
        $forged = ['X-Forwarded-For' => '203.0.113.7'];

        $this->from198()->get(route('login'), $forged)->assertForbidden();

        config(['trustedproxy.proxies' => '198.51.100.0/24, 10.0.0.1']);
        $this->from198()->get(route('login'), $forged)->assertOk();
        $this->from198()->get(route('login'), ['X-Forwarded-For' => '192.0.2.9'])->assertForbidden();
    }

    private function from198(): self
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4']);
    }
}
