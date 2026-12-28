<?php

namespace Tests\Ci;

use App\Models\Customer;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Positive-negative: the right person with wrong or incomplete input is refused with a message and nothing changes */
#[Group('positive-negative')]
class MoneyPrivacyRefusedTest extends TestCase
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

    public function test_credit_refund_without_a_credit_or_twice_is_refused(): void
    {
        $c = $this->demo();
        $c->forceFill(['balance' => 30])->saveQuietly();
        $this->actingAs($c, 'customer')->post(route('myaccount.credit-refund'), ['method' => 'Check'])->assertSessionHasErrors('method');
        $c->forceFill(['balance' => -30])->saveQuietly();
        Refund::where('customer_id', $c->id)->delete();
        $this->post(route('myaccount.credit-refund'), ['method' => 'Check']);
        $this->post(route('myaccount.credit-refund'), ['method' => 'Check'])->assertSessionHasErrors('method');
        $this->assertSame(1, Refund::where('customer_id', $c->id)->where('kind', 'balance')->count());
        $this->post(route('myaccount.credit-refund'), ['method' => 'Bitcoin'])->assertSessionHasErrors('method');
    }

    public function test_unmatched_payment_needs_a_real_account_or_a_return_note(): void
    {
        $this->actingAs($this->user('finance@example.com'));
        $p = DB::table('unmatched_payments')->where('status', 'open')->first();
        $this->post(route('caboose.unmatched.resolve', $p->id), ['do' => 'apply', 'account' => '0000000000'])->assertSessionHasErrors('account');
        $this->post(route('caboose.unmatched.resolve', $p->id), ['do' => 'return'])->assertSessionHasErrors('note');
        $this->post(route('caboose.unmatched.store'), ['received_on' => today()->addDay()->toDateString(), 'amount' => 0, 'method' => 'Cash App'])->assertSessionHasErrors(['received_on', 'amount', 'method']);
        $this->assertDatabaseHas('unmatched_payments', ['id' => $p->id, 'status' => 'open']);
    }

    public function test_caller_matching_too_few_details_is_not_checked(): void
    {
        config(['corral.caller_check.roles' => ['Customer Service']]);
        $c = $this->demo();
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.customers.caller-check', $c), ['caller' => $c->name, 'checks' => ['name']])->assertSessionHasErrors('checks', null, 'caller');
        $this->assertDatabaseMissing('caller_checks', ['customer_id' => $c->id, 'user_id' => $this->user('csr@example.com')->id, 'checks' => json_encode(['name'])]);
        $this->post(route('corral.customers.action.run', [$c, 'balanced-billing']))->assertSessionHasErrors('caller');
    }

    public function test_reason_to_open_and_records_hold_need_text(): void
    {
        config(['corral.open_reason_flags' => ['Fraudulent Order']]);
        $c = $this->demo();
        $c->flags()->create(['flag' => 'Fraudulent Order', 'author' => 'Test']);
        $this->actingAs($this->user('lead@example.com'))->post(route('corral.customers.open-reason.save', $c), ['why' => ''])->assertSessionHasErrors('why');
        $this->get(route('corral.customers.show', $c))->assertRedirect(route('corral.customers.open-reason', $c));
        $this->post(route('corral.customers.records-hold', $c), ['hold_reason' => ''])->assertSessionHasErrors('hold_reason');
        $this->assertNull($c->fresh()->records_hold_at);
    }

    public function test_sign_up_ignores_an_ssn_sent_anyway(): void
    {
        $this->assertNotContains('ssn_last4', Schema::getColumnListing('customers'));
        $this->assertSame([], array_values(array_filter(array_keys(config('corral.caller_check.checks')), fn ($k) => str_contains($k, 'ssn'))));
    }

    public function test_cleanup_skips_closed_accounts_with_a_balance_or_too_recent(): void
    {
        [$owes, $recent] = Customer::where('account', '!=', '1219000000')->orderByDesc('id')->take(2)->get();
        $owes->forceFill(['status' => 'Cancelled', 'closed_on' => today()->subYears(9), 'balance' => 12.5, 'records_hold_at' => null])->saveQuietly();
        $recent->forceFill(['status' => 'Cancelled', 'closed_on' => today()->subYears(2), 'balance' => 0, 'records_hold_at' => null])->saveQuietly();
        $this->artisan('et:closed-account-cleanup');
        $this->assertNull($owes->fresh()->anonymized_at);
        $this->assertNull($recent->fresh()->anonymized_at);
    }
}
