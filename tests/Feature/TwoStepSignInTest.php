<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\TwoStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Two-step sign-in: set it up from Account, then a code from the app (or a backup code) after the password. */
class TwoStepSignInTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function csr(): User
    {
        return User::where('email', 'csr@example.com')->firstOrFail();
    }

    public function test_codes_match_the_standard(): void
    {
        // RFC 6238 test key "12345678901234567890" at 59 seconds: 94287082 (8 digits), so 287082 for 6
        $this->assertSame('287082', TwoStep::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1));
        $this->assertTrue(TwoStep::verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '287 082', 59));
        $this->assertFalse(TwoStep::verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '287082', 59 + 300));
    }

    /** Turn it on as the CSR; returns [secret, backup codes]. */
    private function turnOn(User $u): array
    {
        $this->actingAs($u)->get('/admin/my/two-step')->assertOk()->assertSee('Set Up Two-Step Sign-in');
        $this->post('/admin/my/two-step/start', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/admin/my/two-step/start', ['password' => 'password'])->assertRedirect('/admin/my/two-step');
        $secret = session('two_step_setup');
        $this->get('/admin/my/two-step')->assertSee('Set Up Your App')->assertSee(TwoStep::pretty($secret))->assertSee('otpauth://totp/', false);
        $this->post('/admin/my/two-step/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/admin/my/two-step/confirm', ['code' => TwoStep::code($secret, intdiv(time(), 30))])->assertRedirect('/admin/my/two-step');
        $codes = session('two_step_codes');
        $this->assertCount(10, $codes);
        $this->assertTrue($u->fresh()->hasTwoStep());
        $this->get('/admin/my/two-step')->assertSee('10 backup codes left');

        return [$secret, $codes];
    }

    public function test_turn_on_then_sign_in_needs_the_code(): void
    {
        $u = $this->csr();
        [$secret] = $this->turnOn($u);
        auth()->logout();
        $this->flushSession();

        $this->post('/admin/login', ['email' => $u->email, 'password' => 'password'])->assertRedirect(route('admin.login.two-step'));
        $this->assertGuest();
        $this->get(route('admin.login.two-step'))->assertOk()->assertSee('Two-Step Sign-in');
        $this->post(route('admin.login.two-step.check'), ['code' => '111111'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('admin.login.two-step.check'), ['code' => TwoStep::code($secret, intdiv(time(), 30))])->assertRedirect();
        $this->assertAuthenticatedAs($u);
    }

    public function test_a_backup_code_works_once(): void
    {
        $u = $this->csr();
        [, $codes] = $this->turnOn($u);
        auth()->logout();
        $this->flushSession();
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'password']);
        $this->post(route('admin.login.two-step.check'), ['code' => strtolower($codes[0])])->assertRedirect();
        $this->assertAuthenticatedAs($u);
        $this->assertSame(9, $u->fresh()->backupCodesLeft());

        auth()->logout();
        $this->flushSession();
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'password']);
        $this->post(route('admin.login.two-step.check'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_code_page_needs_a_correct_password_first(): void
    {
        $this->get(route('admin.login.two-step'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.login.two-step.check'), ['code' => '123456'])->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_turn_off_needs_the_password_and_sheriff_can_turn_it_off(): void
    {
        $u = $this->csr();
        $this->turnOn($u);
        $this->delete('/admin/my/two-step', ['password' => 'nope'])->assertSessionHasErrors('password');
        $this->assertTrue($u->fresh()->hasTwoStep());
        $this->delete('/admin/my/two-step', ['password' => 'password'])->assertRedirect();
        $this->assertFalse($u->fresh()->hasTwoStep());

        $this->turnOn($u);
        $admin = User::where('email', 'admin@example.com')->first();
        $this->actingAs($admin)->get(route('sheriff.users.show', $u))->assertSee('Two-Step Sign-in')->assertSee('backup codes left');
        $this->delete(route('sheriff.users.two-step-off', $u))->assertRedirect();
        $this->assertFalse($u->fresh()->hasTwoStep());
        $this->assertSame(1, $u->adminNotifications()->where('kind', 'security')->count());
    }

    public function test_secret_and_codes_are_stored_encrypted(): void
    {
        $u = $this->csr();
        [$secret, $codes] = $this->turnOn($u);
        $raw = \DB::table('users')->where('id', $u->id)->first();
        $this->assertStringNotContainsString($secret, (string) $raw->two_factor_secret);
        $this->assertStringNotContainsString($codes[0], (string) $raw->two_factor_recovery_codes);
        $this->assertStringNotContainsString($codes[0], json_encode(decrypt($raw->two_factor_recovery_codes, false)));   // stored hashed
    }

    public function test_a_role_can_require_two_step_sign_in(): void
    {
        $u = $this->csr();
        $admin = User::where('email', 'admin@example.com')->first();
        $this->actingAs($admin)->get(route('sheriff.roles.index'))->assertOk()->assertSee('Two-Step Required');
        $perms = Role::all()->mapWithKeys(fn ($r) => [$r->id => $r->perms])->all();
        $this->put(route('sheriff.roles.update'), ['perms' => $perms, 'two_step' => [$u->role_id => 1]])->assertRedirect();
        $this->assertTrue($u->role->fresh()->require_two_step);
        $this->assertEqualsCanonicalizing($perms[$u->role_id], $u->role->fresh()->perms);   // apps unchanged

        // Until they set it up, only the two-step page (and password, sign out) opens
        $this->actingAs($u->fresh())->get('/admin/corral')->assertRedirect(route('admin.account.two-step'));
        $this->get('/admin/my/two-step')->assertOk()->assertSee('requires two-step sign-in');
        $this->turnOn($u->fresh());
        $this->get('/admin/corral')->assertOk();
        // and it can't be turned off while the role requires it
        $this->delete('/admin/my/two-step', ['password' => 'password'])->assertForbidden();
        $this->get('/admin/my/two-step')->assertSee('requires two-step sign-in, so it stays on');
        // Other roles are unaffected
        $this->actingAs(User::where('email', 'finance@example.com')->first())->get('/admin/caboose')->assertOk();
    }
}
