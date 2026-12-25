<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\LedgerEntry;
use App\Models\PastDueNotice;
use App\Models\PaymentPlan;
use App\Models\Refund;
use App\Models\Role;
use App\Models\User;
use App\Support\BadDebt;
use App\Support\DepositRefunds;
use App\Support\PastDue;
use App\Support\SelfArrangement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoneyToolsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $who): User
    {
        return User::where('email', $who.'@example.com')->firstOrFail();
    }

    private function pastDue(): Customer
    {
        $c = Customer::where('status', 'Good - On Flow')->whereDoesntHave('paymentPlans')->whereHas('bills')->firstOrFail();
        PaymentPlan::where('customer_id', $c->id)->delete();
        $c->bills()->update(['paid_on' => now()->subMonth()]);
        $c->bills()->orderByDesc('billed_on')->first()->update(['due_on' => today()->subDays(5), 'paid_on' => null]);
        $c->update(['balance' => 150.25]);

        return $c->fresh();
    }

    public function test_customer_sets_up_a_payment_arrangement_and_notices_pause(): void
    {
        $c = $this->pastDue();
        $this->assertNull(SelfArrangement::whyNot($c));
        $this->actingAs($c, 'customer')->get(route('myaccount.arrangement'))->assertOk()->assertSee('Split your balance into payments')->assertSee('$75.12');
        $this->post(route('myaccount.arrangement.store'), ['installments' => 9, 'agree' => 1])->assertSessionHasErrors('installments');
        $this->post(route('myaccount.arrangement.store'), ['installments' => 3, 'agree' => 1])->assertSessionHas('status');
        $plan = PaymentPlan::where('customer_id', $c->id)->sole();
        $this->assertSame(['My Account', 3, '150.25'], [$plan->source, $plan->installments()->count(), (string) $plan->total]);
        $this->assertSame(today()->addDays(7)->toDateString(), $plan->installments()->first()->due_on->toDateString());
        $this->assertTrue($c->flags()->where('flag', 'VIP - Payment Arrangement')->exists());
        $this->assertSame('You already have a payment arrangement.', SelfArrangement::whyNot($c));
        $this->get(route('myaccount.arrangement'))->assertSee('Your payment arrangement');

        $this->assertNull(PastDue::run($c), 'past-due steps wait while the arrangement is active');
        $this->assertSame(0, PastDueNotice::where('customer_id', $c->id)->count());
        $plan->update(['status' => 'missed']);
        $this->assertSame('Payment reminder', PastDue::run($c));
        $this->assertStringContainsString('last year', SelfArrangement::whyNot($c));
    }

    public function test_deposit_refund_after_on_time_bills(): void
    {
        $c = Customer::where('deposit_held', '>', 0)->get()->first(fn ($c) => DepositRefunds::onTime($c) >= 12);
        $this->assertNotNull($c, 'sample data has one');
        $this->assertTrue(DepositRefunds::eligible($c));
        $this->actingAs($this->user('admin'), 'web')->get(route('caboose.deposits'))->assertOk()->assertSee('12 of 12')->assertSee('Request Refund');
        $this->post(route('caboose.deposits.refund', $c))->assertRedirect();
        $r = Refund::where('customer_id', $c->id)->where('kind', 'deposit')->latest('id')->first();
        $this->assertSame((float) $c->deposit_held, $r->amount);
        $this->post(route('caboose.deposits.refund', $c))->assertStatus(422);

        // A late payment starts the count over
        $latest = $c->bills()->where('due_on', '<=', today())->orderByDesc('billed_on')->first();
        $latest->update(['paid_on' => $latest->due_on->copy()->addDays(2)]);
        $this->assertSame(0, DepositRefunds::onTime($c));
    }

    public function test_bad_debt_write_off_and_collections_file(): void
    {
        $owing = BadDebt::queue()->get();
        $this->assertNotEmpty($owing);
        $c = $owing->first();
        $other = Customer::where('status', 'Dropped - Churned')->where('id', '!=', $c->id)->whereDoesntHave('bills', fn ($q) => $q->where('billed_on', '>', today()->subDays(60)))->first()
            ?? tap(Customer::where('status', 'Good - On Flow')->firstOrFail(), function ($x) {
                $x->bills()->update(['billed_on' => today()->subDays(200)]);
                $x->update(['status' => 'Dropped - Churned']);
            });
        $other->update(['balance' => 40]);

        $csr = $this->user('csr');
        $this->actingAs($csr, 'web')->post(route('caboose.bad-debt.decide'), ['ids' => [$c->id], 'do' => 'collections']);
        $this->assertNull($c->fresh()->collections_at, 'no Caboose, no decision');

        $admin = $this->user('admin');
        $this->actingAs($admin, 'web')->get(route('caboose.bad-debt'))->assertOk()->assertSee($c->account);
        $this->post(route('caboose.bad-debt.decide'), ['ids' => [$c->id], 'do' => 'write-off'])->assertSessionHasErrors('reason');
        $owed = (float) $c->balance;
        $this->post(route('caboose.bad-debt.decide'), ['ids' => [$c->id], 'do' => 'write-off', 'reason' => 'No forwarding address'])->assertSessionHas('status', 'Wrote off 1 account, $'.number_format($owed, 2).'.');
        $c->refresh();
        $this->assertSame([0.0, $owed], [(float) $c->balance, (float) $c->written_off_amount]);
        $this->assertTrue(LedgerEntry::where('customer_id', $c->id)->where('description', 'Bad debt write-off')->where('status', 'applied')->exists());

        $this->post(route('caboose.bad-debt.decide'), ['ids' => [$other->id], 'do' => 'collections'])->assertSessionHas('status');
        $csv = $this->get(route('caboose.bad-debt.file'))->assertOk()->getContent();
        $this->assertStringContainsString($other->account, $csv);
        $this->assertStringContainsString('40.00', $csv);
        $this->assertNotNull($other->fresh()->collections_exported_at);
        $this->assertStringNotContainsString($other->account, $this->get(route('caboose.bad-debt.file'))->getContent(), 'already in a file');
        $this->assertStringContainsString($other->account, $this->get(route('caboose.bad-debt.file', ['all' => 1]))->getContent());
    }

    public function test_refund_request_from_corral_notifies_approvers(): void
    {
        $c = Customer::where('deposit_held', '>', 20)->firstOrFail();
        $csr = $this->user('csr');
        $this->actingAs($csr, 'web')->post(route('corral.customers.action.run', [$c, 'refund-request']), ['kind' => 'Deposit', 'amount' => (float) $c->deposit_held + 1, 'method' => 'Check', 'reason' => 'Moving'])
            ->assertSessionHasErrors('amount');
        $this->post(route('corral.customers.action.run', [$c, 'refund-request']), ['kind' => 'Deposit', 'amount' => 20, 'method' => 'ACH', 'reason' => 'Moving'])->assertSessionHas('status', fn ($s) => str_contains($s, 'requested'));
        $r = Refund::where('customer_id', $c->id)->where('requested_by', $csr->id)->sole();
        $this->assertSame(['deposit', 'ACH', 20.0], [$r->kind, $r->method, $r->amount]);
        $this->assertTrue(AdminNotification::where('user_id', $this->user('admin')->id)->where('kind', 'refund')->exists());
        $this->assertFalse(AdminNotification::where('user_id', $csr->id)->where('kind', 'refund')->exists());
    }

    public function test_credit_limit_per_role(): void
    {
        $csr = $this->user('csr');
        $c = Customer::where('status', 'Good - On Flow')->whereDoesntHave('flags', fn ($q) => $q->where('flag', 'VIP - Friends & Family'))->firstOrFail();
        $this->actingAs($csr, 'web')->get(route('corral.customers.action', [$c, 'add-bill-credit']))->assertOk()->assertDontSee('Request Lead Approval');
        $csr->role->update(['credit_limit' => 25]);
        $this->get(route('corral.customers.action', [$c, 'add-bill-credit']))->assertOk()->assertSee('Lead');

        $admin = $this->user('admin');
        $role = Role::where('name', 'Customer Service')->firstOrFail();
        $this->actingAs($admin, 'web')->put(route('sheriff.roles.update'), ['perms' => [$role->id => $role->perms], 'credit_limit' => [$role->id => '250']])->assertSessionHas('status');
        $this->assertSame(250.0, (float) $role->fresh()->credit_limit);
    }
}
