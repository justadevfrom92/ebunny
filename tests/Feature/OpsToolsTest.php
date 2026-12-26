<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillMessage;
use App\Models\Callback;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\Note;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\AccountActions;
use App\Support\BillDelivery;
use App\Support\BillPdf;
use App\Support\ServiceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpsToolsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function lead(): User
    {
        return User::where('email', 'lead@example.com')->firstOrFail();
    }

    public function test_bounced_bills_list_and_resend(): void
    {
        $e = BillDelivery::bounced()->with('bill', 'customer')->firstOrFail();
        $this->actingAs($this->lead())->get(route('corral.bounced-bills'))->assertOk()->assertSee('#'.$e->id)->assertSee('Bounced');
        $c = $e->customer;
        $this->get(route('corral.customers.show', $c))->assertOk()->assertSee('Delivery')->assertSee('Bounced');
        $before = BillDelivery::bounced()->count();
        $this->post(route('corral.customers.bill-resend', [$c, $e->bill]))->assertRedirect();
        $this->assertSame($before - 1, BillDelivery::bounced()->count());
        $this->assertTrue(ContactLog::where('bill_id', $e->bill_id)->where('id', '>', $e->id)->exists());
        $this->assertTrue(Note::where('customer_id', $c->id)->where('action', 'Resend Bill')->exists());
        // A bill that isn't this customer's
        $other = Bill::where('customer_id', '!=', $c->id)->firstOrFail();
        $this->post(route('corral.customers.bill-resend', [$c, $other]))->assertNotFound();
    }

    public function test_service_order_steps_and_list(): void
    {
        $pending = Customer::where('status', 'Pending - Utility Not Answered')->firstOrFail();
        $o = ServiceOrder::for($pending);
        $this->assertSame('confirmed', $o['current']);
        $this->assertNotNull($o['stuck']);
        $on = Customer::where('status', 'Good - On Flow')->whereHas('bills')->firstOrFail();
        $this->assertTrue(ServiceOrder::for($on)['complete']);
        $this->actingAs($this->lead())->get(route('corral.service-orders', ['show' => 'stuck']))->assertOk()->assertSee($pending->account);
        $this->get(route('corral.customers.show', $pending))->assertSee('Service Order')->assertSee('Sent to the utility');
    }

    public function test_service_order_card_in_my_account(): void
    {
        $c = Customer::where('status', 'Pending - Deposit Due')->firstOrFail();
        $c->forceFill(['password' => bcrypt('secret-Passw0rd')])->save();
        $this->actingAs($c, 'customer')->get(route('myaccount.dashboard'))->assertOk()->assertSee('Your Switch to')->assertSee('Deposit needed');
    }

    public function test_bill_messages(): void
    {
        $lead = $this->lead();
        BillMessage::query()->delete();
        $c = Customer::where('status', 'Good - On Flow')->whereHas('bills')->firstOrFail();
        $bill = $c->bills()->orderByDesc('billed_on')->first();
        $this->actingAs($lead)->post(route('rodeo.bill-messages.store'), ['title' => 'T', 'body' => 'Hello there', 'starts_on' => $bill->billed_on->toDateString(), 'ends_on' => $bill->billed_on->toDateString(), 'zips' => '12'])->assertSessionHasErrors('zips');
        $this->post(route('rodeo.bill-messages.store'), ['title' => 'Other ZIP', 'body' => 'Not for you', 'starts_on' => $bill->billed_on->toDateString(), 'ends_on' => $bill->billed_on->toDateString(), 'zips' => '99999'])->assertRedirect();
        $this->assertNull(BillMessage::forBill($bill));
        $this->post(route('rodeo.bill-messages.store'), ['title' => 'Tips', 'body' => 'Save with a smart thermostat', 'starts_on' => $bill->billed_on->copy()->subDay()->toDateString(), 'ends_on' => $bill->billed_on->copy()->addDay()->toDateString(), 'plan_ids' => [$c->plan_id]])->assertRedirect();
        $this->assertSame('Tips', BillMessage::forBill($bill)?->title);
        $this->get(route('rodeo.bill-messages'))->assertOk()->assertSee('Save with a smart thermostat');
        $this->assertStringContainsString('smart thermostat', BillPdf::build($bill)->output('x'));
        $c->forceFill(['password' => bcrypt('secret-Passw0rd')])->save();
        auth('web')->logout();
        $this->actingAs($c, 'customer')->get(route('myaccount.bills'))->assertOk()->assertSee('Save with a smart thermostat');
    }

    public function test_rising_bills(): void
    {
        $this->actingAs($this->lead())->get(route('corral.rising-bills', ['min' => 15]))->assertOk()->assertSee('Why it changed');
    }

    public function test_merge_moves_tickets_and_call_backs_and_previews(): void
    {
        $lead = $this->lead();
        [$keep, $dup] = Customer::where('status', 'Good - On Flow')->orderBy('id')->limit(2)->get()->all();
        $cb = Callback::create(['customer_id' => $dup->id, 'phone' => '(555) 555-0142', 'call_at' => now()->addDay(), 'reason' => 'Moving', 'status' => 'open']);
        $t = SupportTicket::firstOrFail();
        $t->forceFill(['customer_id' => $dup->id])->save();
        $preview = AccountActions::mergePreview($dup);
        $this->assertArrayHasKey('call backs', $preview);
        $this->assertArrayHasKey('tickets', $preview);
        $this->actingAs($lead)->get(route('corral.customers.action', [$keep, 'merge-account']).'?account='.$dup->account)->assertOk()->assertSee('Comes over:')->assertSee('call backs');
        (new AccountActions($keep, $lead))->mergeAccount(['account' => $dup->account]);
        $this->assertSame($keep->id, $cb->fresh()->customer_id);
        $this->assertSame($keep->id, $t->fresh()->customer_id);
        $this->assertSame($keep->id, $dup->fresh()->merged_into_id);
    }
}
