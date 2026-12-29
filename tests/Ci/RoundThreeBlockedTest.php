<?php

namespace Tests\Ci;

use App\Models\Customer;
use App\Models\PolicyUpdate;
use App\Models\RatingFollowup;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Negative-negative: the wrong person (or nobody) → blocked and nothing changes */
#[Group('negative-negative')]
class RoundThreeBlockedTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_signed_out_people_reach_none_of_the_new_pages(): void
    {
        foreach (['sheriff.on-call', 'sheriff.policies', 'lando.website-checks', 'lando.help-articles', 'ranger.auto-tags', 'ranger.bad-ratings', 'corral.missed-calls', 'corral.wrap-up'] as $r) {
            $this->get(route($r))->assertRedirect();
        }
    }

    public function test_the_phone_hook_refuses_a_wrong_or_missing_token(): void
    {
        config(['services.phone_hook.token' => 'right']);
        $this->postJson(route('hooks.phone.missed'), ['phone' => '7135550100'])->assertForbidden();
        $this->withHeader('X-Phone-Token', 'wrong')->postJson(route('hooks.phone.missed'), ['phone' => '7135550100'])->assertForbidden();
        config(['services.phone_hook.token' => '']);
        $this->withHeader('X-Phone-Token', '')->postJson(route('hooks.phone.missed'), ['phone' => '7135550100'])->assertForbidden();
    }

    public function test_reps_cannot_see_wrap_up_time_or_close_bad_rating_follow_ups(): void
    {
        $csr = $this->user('csr@example.com');
        $this->actingAs($csr)->get(route('corral.wrap-up'))->assertForbidden();
        $t = SupportTicket::whereIn('status', ['solved', 'closed'])->whereNull('rating')->firstOrFail();
        $t->update(['rating' => 'bad']);
        $f = RatingFollowup::where('support_ticket_id', $t->id)->firstOrFail();
        $this->post(route('ranger.bad-ratings.resolve', $f), ['outcome' => 'called', 'note' => 'x'])->assertForbidden();
        $this->assertSame('open', $f->fresh()->status);
    }

    public function test_reps_cannot_use_sheriff_or_lando_pages(): void
    {
        $csr = $this->user('csr@example.com');
        $this->actingAs($csr)->get(route('sheriff.on-call'))->assertRedirect(route('admin.launcher', ['denied' => 'sheriff']));
        $this->post(route('sheriff.policies.store'), ['title' => 'Sneaky', 'body' => 'x'])->assertRedirect(route('admin.launcher', ['denied' => 'sheriff']));
        $this->assertFalse(PolicyUpdate::where('title', 'Sneaky')->exists());
        $this->get(route('lando.help-articles'))->assertRedirect(route('admin.launcher', ['denied' => 'lando']));
        $this->post(route('lando.help-articles.run'))->assertRedirect(route('admin.launcher', ['denied' => 'lando']));
    }

    public function test_a_policy_meant_for_another_role_is_hidden(): void
    {
        $admin = $this->user('admin@example.com');
        $p = PolicyUpdate::create(['title' => 'Admins only', 'body' => 'x', 'roles' => [$admin->role_id], 'created_by' => $admin->id]);
        $this->actingAs($this->user('csr@example.com'))->get(route('admin.policies.show', $p))->assertNotFound();
        $this->post(route('admin.policies.confirm', $p))->assertNotFound();
        $this->assertSame(0, $p->reads()->count());
    }

    public function test_a_customer_cannot_reach_staff_unlock(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $c->forceFill(['login_locked_at' => now()])->saveQuietly();
        $this->actingAs($c, 'customer')->post(route('corral.customers.unlock-login', $c))->assertRedirect();
        $this->assertNotNull($c->fresh()->login_locked_at);
    }

    public function test_auditor_cannot_unlock_logins(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $c->forceFill(['login_locked_at' => now()])->saveQuietly();
        $this->actingAs($this->user('auditor@example.com'))->post(route('corral.customers.unlock-login', $c))->assertSessionHasErrors();
        $this->assertNotNull($c->fresh()->login_locked_at);
    }
}
