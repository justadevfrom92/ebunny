<?php

namespace Tests\Ci;

use App\Models\Customer;
use App\Models\Market;
use App\Models\Plan;
use App\Models\SignupReview;
use App\Models\User;
use App\Support\EflCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Negative-negative: the wrong person (or nobody) can't see or change these, and nothing is saved. */
#[Group('negative-negative')]
class FloorChecksBlockedTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_signed_out_visitors_are_sent_to_sign_in(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $r = EflCheck::rows()->firstOrFail();
        foreach ([route('caboose.late-fees'), route('astro.efl.index'), route('astro.efl.edit', [$r['plan'], $r['market']]), route('corral.signup-reviews'), route('admin.account.work')] as $url) {
            $this->get($url)->assertRedirect(route('admin.login'));
        }
        $this->post(route('corral.customers.attempts', $c), ['method' => 'call', 'outcome' => 'No answer'])->assertRedirect(route('admin.login'));
        $this->postJson(route('corral.customers.here', $c))->assertUnauthorized();
        $this->assertDatabaseMissing('contact_attempts', ['customer_id' => $c->id, 'user_id' => null, 'outcome' => 'No answer', 'note' => null, 'method' => 'call', 'created_at' => now()]);
    }

    public function test_staff_without_the_app_are_turned_away(): void
    {
        $csr = $this->user('csr@example.com');   // Customer Service: no Caboose, Astro or Sheriff
        $r = EflCheck::rows()->firstOrFail();
        $this->actingAs($csr)->get(route('caboose.late-fees'))->assertRedirect(route('admin.launcher', ['denied' => 'caboose']));
        $this->get(route('astro.efl.index'))->assertRedirect(route('admin.launcher', ['denied' => 'astro']));
        $this->put(route('astro.efl.update', [$r['plan'], $r['market']]), ['kwh500' => 1, 'kwh1000' => 1, 'kwh2000' => 1, 'effective_on' => today()->toDateString()])->assertRedirect(route('admin.launcher', ['denied' => 'astro']));
        $this->assertDatabaseMissing('efl_prices', ['plan_id' => $r['plan']->id, 'market_id' => $r['market']->id, 'kwh500' => 1]);
        $this->put(route('sheriff.roles.update'), ['idle_minutes' => [$csr->role_id => 600]])->assertRedirect(route('admin.launcher', ['denied' => 'sheriff']));
        $this->assertNotSame(600, (int) $csr->role->fresh()->idle_minutes);
    }

    public function test_only_a_lead_decides_a_held_sign_up(): void
    {
        $review = SignupReview::where('status', 'open')->firstOrFail();
        $this->actingAs($this->user('csr@example.com'))->get(route('corral.signup-reviews'))->assertOk()->assertSee('Held: a Lead decides');
        $this->post(route('corral.signup-reviews.decide', $review), ['decision' => 'cleared', 'note' => 'Looks fine'])->assertForbidden();
        $this->assertSame('open', $review->fresh()->status);
    }

    public function test_an_efl_page_for_a_plan_with_no_rate_there_is_not_found(): void
    {
        $plan = Plan::create(['type' => 'Resi', 'term' => 12, 'name' => 'Sample No Rate', 'internal' => 'SAMPLE-NORATE', 'slug' => 'sample-no-rate']);
        $this->actingAs($this->user('admin@example.com'))->get(route('astro.efl.edit', [$plan, Market::firstOrFail()]))->assertNotFound();
    }

    public function test_a_customer_cant_reach_staff_tools(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($c, 'customer')->get(route('caboose.late-fees'))->assertRedirect(route('admin.login'));
        $this->get(route('corral.signup-reviews'))->assertRedirect(route('admin.login'));
    }
}
