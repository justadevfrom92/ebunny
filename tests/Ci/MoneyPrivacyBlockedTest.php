<?php

namespace Tests\Ci;

use App\Models\Customer;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Negative-negative: the wrong person (or nobody) can't reach these at all */
#[Group('negative-negative')]
class MoneyPrivacyBlockedTest extends TestCase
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

    public function test_signed_out_people_cannot_reveal_or_refund(): void
    {
        $this->post(route('corral.customers.reveal', [$this->demo(), 'ssn']))->assertRedirect(route('admin.login'));
        $this->post(route('myaccount.credit-refund'), ['method' => 'Check'])->assertRedirect(route('myaccount.login'));
    }

    public function test_staff_who_are_not_leads_cannot_place_holds_or_see_the_forecast(): void
    {
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.customers.records-hold', $this->demo()), ['hold_reason' => 'x'])->assertForbidden();
        $this->get(route('corral.queue-forecast'))->assertForbidden();
        $this->assertNull($this->demo()->records_hold_at);
    }

    public function test_people_without_the_app_cannot_open_the_new_pages(): void
    {
        $this->actingAs($this->user('csr@example.com'))->get(route('sheriff.slow-pages'))->assertRedirect(route('admin.launcher', ['denied' => 'sheriff']));
        $this->get(route('caboose.unmatched'))->assertRedirect(route('admin.launcher', ['denied' => 'caboose']));
        $this->get(route('caboose.deposit-interest'))->assertRedirect(route('admin.launcher', ['denied' => 'caboose']));
        $this->actingAs($this->user('pricing@example.com'))->get(route('corral.area-mismatches'))->assertRedirect(route('admin.launcher', ['denied' => 'corral']));
    }

    public function test_auditor_cannot_post_money_or_hold_changes(): void
    {
        $this->actingAs($this->user('auditor@example.com'))->post(route('caboose.unmatched.store'), ['received_on' => today()->toDateString(), 'amount' => 5, 'method' => 'Check', 'payer' => 'Blocked'])
            ->assertSessionHasErrors('read_only');
        $this->assertDatabaseMissing('unmatched_payments', ['payer' => 'Blocked']);
        $this->postJson(route('corral.customers.reveal', [$this->demo(), 'ssn']))->assertForbidden();
    }

    public function test_a_customer_cannot_see_another_customers_ticket_twin(): void
    {
        $mine = $this->demo();
        $other = Customer::where('id', '!=', $mine->id)->firstOrFail();
        $t = SupportTicket::create(['customer_id' => $other->id, 'name' => $other->name, 'email' => $other->email ?? '', 'subject' => 'Not yours', 'topic' => 'plan', 'channel' => 'My Account', 'status' => 'new', 'priority' => 'normal', 'last_activity_at' => now()]);
        $this->actingAs($mine, 'customer')->withSession(['twin' => $t->id])->get(route('myaccount.support.create'))->assertOk()->assertDontSee('Not yours')->assertDontSee($t->number());
    }
}
