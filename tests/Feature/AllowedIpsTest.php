<?php

namespace Tests\Feature;

use App\Models\AllowedIp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sheriff → Allowed IPs: while the list has entries, staff sign in only from those addresses (except people allowed anywhere). */
class AllowedIpsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function onIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    public function test_list_limits_sign_in_and_cant_lock_out_the_admin(): void
    {
        $admin = User::where('email', 'admin@example.com')->first();
        $csr = User::where('email', 'csr@example.com')->first();
        $this->onIp('203.0.113.10')->actingAs($admin)->get(route('sheriff.allowed-ips'))->assertOk()->assertSee('Off: staff can sign in from anywhere');

        // The first entry has to include your own address
        $this->post(route('sheriff.allowed-ips.store'), ['range' => '198.51.100.0/24', 'label' => 'VPN'])->assertSessionHasErrors('range');
        $this->post(route('sheriff.allowed-ips.store'), ['range' => 'not-an-ip', 'label' => 'x'])->assertSessionHasErrors('range');
        $this->post(route('sheriff.allowed-ips.store'), ['range' => '203.0.113.0/24', 'label' => 'Austin HQ'])->assertRedirect();
        $this->post(route('sheriff.allowed-ips.store'), ['range' => '198.51.100.7', 'label' => 'VPN'])->assertRedirect();
        $this->assertTrue(AllowedIp::active());

        auth()->logout();
        $this->onIp('192.0.2.50')->post('/admin/login', ['email' => $csr->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->onIp('198.51.100.7')->post('/admin/login', ['email' => $csr->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($csr);

        // A signed-in session on an address that isn't allowed is signed out
        $this->onIp('192.0.2.50')->get('/admin/corral')->assertRedirect(route('admin.login'));
        $this->assertGuest();

        // Removing the entry you're on is refused; others can go
        $hq = AllowedIp::where('label', 'Austin HQ')->first();
        $this->onIp('203.0.113.10')->actingAs($admin)->delete(route('sheriff.allowed-ips.destroy', $hq))->assertSessionHasErrors('range');
        $this->onIp('203.0.113.10')->delete(route('sheriff.allowed-ips.destroy', AllowedIp::where('label', 'VPN')->first()))->assertRedirect();
    }

    public function test_someone_allowed_anywhere_can_sign_in_from_any_address(): void
    {
        $admin = User::where('email', 'admin@example.com')->first();
        $csr = User::where('email', 'csr@example.com')->first();
        AllowedIp::create(['range' => '203.0.113.0/24', 'label' => 'Austin HQ']);
        $this->onIp('203.0.113.10')->actingAs($admin)->put(route('sheriff.users.ip-anywhere', $csr), ['ip_anywhere' => 1])->assertSessionHasErrors('ip_anywhere_reason');
        $this->onIp('203.0.113.10')->put(route('sheriff.users.ip-anywhere', $csr), ['ip_anywhere' => 1, 'ip_anywhere_reason' => 'Works from home'])->assertRedirect();
        $this->get(route('sheriff.users.show', $csr))->assertSee('Any IP address')->assertSee('Works from home');
        auth()->logout();
        $this->onIp('192.0.2.50')->post('/admin/login', ['email' => $csr->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($csr);
    }
}
