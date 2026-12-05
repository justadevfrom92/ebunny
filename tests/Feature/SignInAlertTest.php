<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sign-in alerts: a notification when an account signs in from a browser and IP address it hasn't used before. */
class SignInAlertTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function signIn(User $u, string $ip, string $ua): void
    {
        auth()->logout();
        $this->flushSession();
        $this->withServerVariables(['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $ua])
            ->post('/admin/login', ['email' => $u->email, 'password' => 'password'])->assertRedirect();
    }

    public function test_new_browser_or_ip_sends_an_alert_once(): void
    {
        $u = User::where('email', 'csr@example.com')->firstOrFail();
        $alerts = fn () => $u->adminNotifications()->where('kind', 'security')->where('title', 'like', 'New sign-in%')->count();
        $this->assertSame(0, $alerts());

        $this->signIn($u, '198.51.100.200', 'Mozilla/5.0 (Windows NT 10.0) Firefox/131.0');
        $this->assertSame(1, $alerts());
        $n = $u->adminNotifications()->latest('id')->first();
        $this->assertStringContainsString('Firefox on Windows', $n->title);
        $this->assertStringContainsString('198.51.100.200', $n->body);
        $this->assertStringContainsString('/admin/my/signed-in/', $n->url);

        $this->signIn($u, '198.51.100.200', 'Mozilla/5.0 (Windows NT 10.0) Firefox/131.0');   // same browser and IP: no alert
        $this->assertSame(1, $alerts());
        $this->signIn($u, '198.51.100.201', 'Mozilla/5.0 (Windows NT 10.0) Firefox/131.0');   // new IP
        $this->assertSame(2, $alerts());
    }

    public function test_alerts_can_be_turned_off_in_settings(): void
    {
        $u = User::where('email', 'csr@example.com')->firstOrFail();
        $kinds = array_values(array_diff(array_keys(AdminNotification::KINDS), ['security']));
        $this->actingAs($u)->put(route('admin.settings.save'), ['kinds' => $kinds])->assertRedirect();
        $this->signIn($u->fresh(), '198.51.100.250', 'Mozilla/5.0 (Macintosh; Mac OS X) Safari/605');
        $this->assertSame(0, $u->adminNotifications()->where('kind', 'security')->count());
    }
}
