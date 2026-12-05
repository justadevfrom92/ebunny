<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PasswordRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Employee password rules: minimum length, no reuse of the last few, a new one after so many days. */
class PasswordRulesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function csr(): User
    {
        return User::where('email', 'csr@example.com')->firstOrFail();
    }

    private function change(string $current, string $new)
    {
        return $this->put('/admin/my/password', ['current_password' => $current, 'password' => $new, 'password_confirmation' => $new]);
    }

    public function test_too_short_or_no_numbers_is_refused(): void
    {
        $this->actingAs($this->csr());
        $this->change('password', 'short1')->assertSessionHasErrors('password');
        $this->change('password', 'longbutnonumbers')->assertSessionHasErrors('password');
        $this->change('password', 'Longenough2026')->assertSessionHasNoErrors();
    }

    public function test_the_last_five_passwords_cant_be_reused(): void
    {
        $u = $this->csr();
        $this->actingAs($u);
        $this->change('password', 'password')->assertSessionHasErrors('password');   // the current one
        $pw = ['Firstpass2026', 'Secondpass2026', 'Thirdpass2026', 'Fourthpass2026', 'Fifthpass2026'];
        $cur = 'password';
        foreach ($pw as $p) {
            $this->change($cur, $p)->assertSessionHasNoErrors();
            $cur = $p;
        }
        $this->change($cur, 'Secondpass2026')->assertSessionHasErrors('password');    // one of the last 5
        $this->change($cur, 'Sixthpass2026')->assertSessionHasNoErrors();
        $this->change('Sixthpass2026', 'Firstpass2026')->assertSessionHasNoErrors();  // 6 changes ago: allowed again
    }

    public function test_an_old_password_must_be_changed_before_using_the_admin(): void
    {
        $u = $this->csr();
        $u->forceFill(['password_changed_at' => now()->subDays(91)])->save();
        $this->assertTrue(PasswordRules::mustChange($u->fresh()));
        $this->actingAs($u->fresh())->get('/admin/corral')->assertRedirect(route('admin.account.password'));
        $this->get('/admin/my/password')->assertOk()->assertSee('more than 90 days old');
        $this->change('password', 'Brandnew2026x')->assertSessionHasNoErrors();
        $this->get('/admin/corral')->assertOk();
    }

    public function test_a_password_an_administrator_sets_is_changed_at_next_sign_in(): void
    {
        $u = $this->csr();
        $this->actingAs(User::where('email', 'admin@example.com')->first())
            ->patch(route('sheriff.users.update', $u), ['password' => 'Temporary2026'])->assertSessionHasNoErrors();
        $this->assertNull($u->fresh()->password_changed_at);
        $this->actingAs($u->fresh())->get('/admin')->assertRedirect(route('admin.account.password'));
        $this->get('/admin/my/password')->assertSee('An administrator set your password');
    }
}
