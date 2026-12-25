<?php

namespace Tests\Feature;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ServiceAddress;
use App\Models\SmsReply;
use App\Models\User;
use App\Support\CustomerReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CustomerMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function customer(string $lang = 'English'): Customer
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $c->update(['language' => $lang, 'phone_type' => 'mobile']);

        return $c->fresh();
    }

    public function test_a_new_payment_gets_one_receipt_text(): void
    {
        $c = $this->customer();
        $p = Payment::create(['customer_id' => $c->id, 'reference' => 'RCPT-1', 'paid_on' => today(), 'amount' => 82.5, 'method' => 'Card', 'source' => 'MyAccount', 'status' => 'Success']);
        Payment::create(['customer_id' => $c->id, 'reference' => 'RCPT-2', 'paid_on' => today(), 'amount' => 10, 'method' => 'Card', 'source' => 'AutoPay', 'status' => 'Failed']);

        $this->artisan('et:payment-receipts')->expectsOutputToContain('1 payment receipt sent')->assertSuccessful();
        $log = ContactLog::where('customer_id', $c->id)->where('template', 'Payment receipt')->sole();
        $this->assertSame('SMS', $log->channel);
        $this->assertSame('Hi '.$c->first_name.', we got your $82.50 payment on '.today()->format('n/j/Y').' for account 1219000000. Thank you!', $log->body);
        $this->assertNotNull($p->fresh()->receipt_sent_at);

        $this->artisan('et:payment-receipts')->expectsOutputToContain('No new payments')->assertSuccessful();
    }

    public function test_spanish_customers_get_spanish_messages(): void
    {
        $c = $this->customer('Spanish');
        Payment::create(['customer_id' => $c->id, 'reference' => 'RCPT-ES', 'paid_on' => today(), 'amount' => 40, 'method' => 'Card', 'source' => 'MyAccount', 'status' => 'Success']);
        $this->artisan('et:payment-receipts')->assertSuccessful();
        $this->assertStringStartsWith('Hola '.$c->first_name.', recibimos su pago de $40.00', ContactLog::where('customer_id', $c->id)->where('template', 'Payment receipt')->value('body'));

        $reply = SmsReply::where('name', 'Payment received')->firstOrFail();
        $this->assertStringStartsWith('Hola '.$c->first_name, $reply->textFor($c));
        $this->assertStringStartsWith('Hi ', $reply->textFor($this->customer('English')));

        $t = EmailTemplate::firstOrFail();
        $t->update(['subject_es' => 'Hola {{first_name}}', 'body_es' => '<p>Su cuenta {{account}}</p>']);
        $this->assertSame('Hola '.$c->first_name, $t->renderSubject($c->fresh()->forceFill(['language' => 'Spanish'])));
        $this->assertStringContainsString('Su cuenta 1219000000', $t->renderBody($c->forceFill(['language' => 'Spanish'])));
        $this->assertStringNotContainsString('Su cuenta', $t->renderBody($c->forceFill(['language' => 'English'])));
    }

    public function test_staff_set_the_language_and_customers_can_too(): void
    {
        $c = $this->customer();
        $this->actingAs(User::where('email', 'csr@example.com')->firstOrFail(), 'web')
            ->post(route('corral.customers.action.run', [$c, 'language']), ['language' => 'Spanish'])->assertRedirect();
        $this->assertSame('Spanish', $c->fresh()->language);
        $this->assertTrue($c->notes()->where('body', 'like', '%Spanish (was English)%')->exists());
    }

    public function test_move_dates_get_one_reminder(): void
    {
        $c = $this->customer();
        $a = ServiceAddress::create(['customer_id' => $c->id, 'street' => '9 Test Way', 'city' => 'Austin', 'zip' => '78701', 'ordered_at' => now(), 'service_start' => today()->addDays(3)]);
        ServiceAddress::create(['customer_id' => $c->id, 'street' => '10 Later Rd', 'city' => 'Austin', 'zip' => '78701', 'ordered_at' => now(), 'service_start' => today()->addDays(9)]);
        $this->artisan('et:move-reminders')->assertSuccessful();
        $sent = ContactLog::where('customer_id', $c->id)->where('template', 'Move-in reminder')->get();
        $this->assertSame(['Email', 'SMS'], $sent->pluck('channel')->sort()->values()->all());
        $this->assertStringContainsString('9 Test Way, Austin starts '.today()->addDays(3)->format('n/j/Y').' (in 3 days)', $sent->first()->body);
        $this->assertNotNull($a->fresh()->start_reminded_at);
        $this->artisan('et:move-reminders')->assertSuccessful();
        $this->assertSame(2, ContactLog::where('customer_id', $c->id)->where('template', 'Move-in reminder')->count());
    }

    public function test_expiring_autopay_card_gets_one_reminder_per_expiry(): void
    {
        $this->travelTo(Carbon::parse('2027-03-12 12:00'));   // a card marked 03/2027 works through 3/31
        $c = $this->customer();
        PaymentMethod::query()->update(['autopay' => false]);
        $m = PaymentMethod::create(['customer_id' => $c->id, 'type' => 'Credit Card', 'last4' => '5151', 'expires' => '03/2027', 'vendor' => 'Stripe', 'autopay' => true]);
        PaymentMethod::create(['customer_id' => $c->id, 'type' => 'Credit Card', 'last4' => '6161', 'expires' => '03/2027', 'vendor' => 'Stripe', 'autopay' => false]);
        $this->assertSame('2027-03-31', CustomerReminders::lastDay($m->expires)->toDateString());

        $this->artisan('et:card-expiring')->assertSuccessful();
        $this->assertSame(2, ContactLog::where('customer_id', $c->id)->where('template', 'AutoPay card expiring')->count(), 'email and text, for the AutoPay card only');
        $this->assertStringContainsString('the card ending 5151 that pays your bill with AutoPay expires '.$m->expires, ContactLog::where('customer_id', $c->id)->where('template', 'AutoPay card expiring')->value('body'));
        $this->artisan('et:card-expiring')->expectsOutputToContain('No AutoPay cards expiring soon')->assertSuccessful();
        $this->assertSame(2, ContactLog::where('customer_id', $c->id)->where('template', 'AutoPay card expiring')->count());

        // A new card on file (new expiry) gets its own reminder when its time comes
        $m->update(['expires' => '01/2099']);
        $this->assertCount(0, CustomerReminders::cardsDue());
    }
}
