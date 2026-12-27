<?php

namespace Tests\Ci;

use App\Models\Callback;
use App\Models\ContactAttempt;
use App\Models\Customer;
use App\Models\Role;
use App\Models\SignupReview;
use App\Models\User;
use App\Support\EflCheck;
use App\Support\LateFees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Positive-negative: the right person with bad input is told what's wrong, and nothing is saved. */
#[Group('positive-negative')]
class FloorChecksRefusedTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function demo(): Customer
    {
        return Customer::where('account', '1219000000')->firstOrFail();
    }

    public function test_a_contact_attempt_over_the_daily_limit_needs_log_it_anyway(): void
    {
        $c = $this->demo();
        ContactAttempt::where('customer_id', $c->id)->delete();
        DB::table('phonecalls')->where('customer_id', $c->id)->delete();
        foreach (range(1, config('corral.contact_attempts.daily_limit')) as $i) {
            ContactAttempt::create(['customer_id' => $c->id, 'method' => 'call', 'outcome' => 'No answer']);
        }
        $csr = $this->user('csr@example.com');
        $this->actingAs($csr)->post(route('corral.customers.attempts', $c), ['method' => 'call', 'outcome' => 'No answer'])->assertSessionHasErrors('over_limit');
        $this->post(route('corral.customers.attempts', $c), ['method' => 'call', 'outcome' => 'Bounced'])->assertSessionHasErrors('outcome');
        $this->assertSame(config('corral.contact_attempts.daily_limit'), ContactAttempt::where('customer_id', $c->id)->count());
        $this->post(route('corral.customers.attempts', $c), ['method' => 'call', 'outcome' => 'No answer', 'over_limit' => 1])->assertSessionHasNoErrors();
    }

    public function test_a_late_fee_skip_for_the_wrong_due_date_is_refused(): void
    {
        $row = null;
        for ($d = 1; $d <= 31 && ! $row; $d++) {
            $row = LateFees::preview(today('America/Chicago')->addDays($d))->first();
        }
        $this->assertNotNull($row);
        $admin = $this->user('admin@example.com');
        $before = DB::table('late_fee_skips')->count();
        $this->actingAs($admin)->post(route('caboose.late-fees.skip', $row['c']), ['due_on' => '2001-01-01', 'reason' => 'x'])->assertSessionHasErrors();
        $this->post(route('caboose.late-fees.skip', $row['c']), ['due_on' => $row['c']->due_date->toDateString()])->assertSessionHasErrors('reason');
        $this->assertSame($before, DB::table('late_fee_skips')->count());
    }

    public function test_a_call_back_window_that_isnt_offered_is_refused(): void
    {
        $c = $this->demo();
        $before = Callback::count();
        $this->actingAs($c, 'customer')->post(route('myaccount.callback'), ['day' => array_key_first(Callback::days()), 'window' => '03:00', 'reason' => config('corral.callbacks.reasons')[0], 'phone' => '(555) 555-0101'])->assertSessionHasErrors('window');
        $this->post(route('myaccount.callback'), ['day' => '2001-01-01', 'window' => '08:00', 'reason' => config('corral.callbacks.reasons')[0], 'phone' => '(555) 555-0101'])->assertSessionHasErrors('day');
        $this->assertSame($before, Callback::count());
    }

    public function test_a_birthday_that_doesnt_exist_is_refused(): void
    {
        $c = $this->demo();
        $base = ['email' => 'demo@example.com', 'phone' => '(555) 555-0101', 'phone_type' => 'mobile', 'language' => 'English', 'billing_street' => '1 Sample St', 'billing_city' => 'Sampleton', 'billing_state' => 'TX', 'billing_zip' => '75001'];
        $this->actingAs($c, 'customer')->put(route('myaccount.profile.update'), $base + ['birth_month' => 2, 'birth_day' => 31])->assertSessionHasErrors('birth_day');
        $this->put(route('myaccount.profile.update'), $base + ['birth_month' => 4])->assertSessionHasErrors('birth_day');
        $this->assertNotSame(2, (int) $c->fresh()->birth_month);
    }

    public function test_an_authorized_user_needs_a_real_phone_and_relationship(): void
    {
        $c = $this->demo();
        $n = count($c->authorized_users ?? []);
        $this->actingAs($c, 'customer')->post(route('myaccount.authorized.store'), ['name' => 'Pat Sample', 'phone' => '12', 'relationship' => 'Roommate'])->assertSessionHasErrors('phone');
        $this->post(route('myaccount.authorized.store'), ['name' => 'Pat Sample', 'phone' => '(555) 555-0188', 'relationship' => 'Best friend forever'])->assertSessionHasErrors('relationship');
        $this->assertCount($n, $c->fresh()->authorized_users ?? []);
    }

    public function test_efl_prices_must_be_numbers_in_range(): void
    {
        $r = EflCheck::rows()->firstOrFail();
        $this->actingAs($this->user('admin@example.com'))->put(route('astro.efl.update', [$r['plan'], $r['market']]), ['kwh500' => 'abc', 'kwh1000' => -1, 'kwh2000' => 999, 'effective_on' => 'soon'])
            ->assertSessionHasErrors(['kwh500', 'kwh1000', 'kwh2000', 'effective_on']);
        $this->assertDatabaseMissing('efl_prices', ['plan_id' => $r['plan']->id, 'market_id' => $r['market']->id, 'kwh2000' => 999]);
    }

    public function test_a_sign_up_decision_needs_a_note(): void
    {
        $review = SignupReview::where('status', 'open')->firstOrFail();
        $this->actingAs($this->user('lead@example.com'))->post(route('corral.signup-reviews.decide', $review), ['decision' => 'cleared', 'note' => ''])->assertSessionHasErrors('note');
        $this->post(route('corral.signup-reviews.decide', $review), ['decision' => 'maybe', 'note' => 'x'])->assertSessionHasErrors('decision');
        $this->assertSame('open', $review->fresh()->status);
    }

    public function test_idle_minutes_outside_5_to_720_are_refused(): void
    {
        $role = Role::where('name', 'Customer Service')->firstOrFail();
        $before = $role->idle_minutes;
        $perms = Role::all()->mapWithKeys(fn ($r) => [$r->id => $r->perms ?? []])->all();
        $this->actingAs($this->user('admin@example.com'))->put(route('sheriff.roles.update'), ['perms' => $perms, 'idle_minutes' => [$role->id => 2]])->assertSessionHasErrors('idle_minutes.'.$role->id);
        $this->put(route('sheriff.roles.update'), ['perms' => $perms, 'idle_minutes' => [$role->id => 9999]])->assertSessionHasErrors('idle_minutes.'.$role->id);
        $this->assertSame($before, $role->fresh()->idle_minutes);
    }
}
