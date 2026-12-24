<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\User;
use App\Support\TextHours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Texts only go to customers 9 AM to 8 PM their time; outside that they're held until their 9 AM. */
class TextHoursTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.integrations.sms.env' => ['SMS_SID' => 'x']]);   // as if texting is set up
    }

    private function customer(string $zip = '77001'): Customer
    {
        $c = Customer::whereDoesntHave('flags', fn ($q) => $q->where('flag', 'VIP - Friends & Family'))->firstOrFail();
        $c->update(['zip' => $zip]);

        return $c->fresh();
    }

    public function test_hours_follow_the_customers_time_zone(): void
    {
        $houston = $this->customer('77001');
        $at = Carbon::parse('2026-12-05 14:30', 'UTC');   // 8:30 AM Central
        $this->assertFalse(TextHours::open($houston, $at));
        $this->assertSame('2026-12-05 15:00', TextHours::nextOpen($houston, $at)->format('Y-m-d H:i'));   // 9 AM Central
        $this->assertTrue(TextHours::open($houston, Carbon::parse('2026-12-05 15:00', 'UTC')));
        $this->assertFalse(TextHours::open($houston, Carbon::parse('2026-12-06 02:05', 'UTC')));          // 8:05 PM Central
        $this->assertSame('2026-12-06 15:00', TextHours::nextOpen($houston, Carbon::parse('2026-12-06 02:05', 'UTC'))->format('Y-m-d H:i'));

        $elPaso = $this->customer('79901');
        $this->assertSame('America/Denver', TextHours::timezone($elPaso));
        $this->assertFalse(TextHours::open($elPaso, Carbon::parse('2026-12-05 15:30', 'UTC')));          // 8:30 AM Mountain
    }

    public function test_a_text_from_corral_at_night_is_held_then_sent_at_9(): void
    {
        $c = $this->customer();
        $this->travelTo(Carbon::parse('2026-12-05 03:00', 'UTC'));   // 9 PM Central
        $this->actingAs(User::where('email', 'csr@example.com')->first())
            ->post(route('corral.customers.action.run', [$c, 'send-text']), ['message' => 'Your order shipped'])
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'held') && str_contains($s, '9:00 AM their time'));
        $t = ContactLog::where('customer_id', $c->id)->latest('id')->first();
        $this->assertSame(['held', '2026-12-05 15:00'], [$t->status, $t->send_after->format('Y-m-d H:i')]);

        $this->artisan('et:release-texts')->assertSuccessful();
        $this->assertSame('held', $t->fresh()->status);   // not 9 AM yet
        $this->travelTo(Carbon::parse('2026-12-05 15:01', 'UTC'));
        $this->artisan('et:release-texts')->assertSuccessful();
        $this->assertSame('queued', $t->fresh()->status);
    }

    public function test_daytime_texts_go_right_away_and_campaign_texts_follow_the_same_hours(): void
    {
        $c = $this->customer();
        $this->travelTo(Carbon::parse('2026-12-05 18:00', 'UTC'));   // noon Central
        $this->actingAs(User::where('email', 'csr@example.com')->first())
            ->post(route('corral.customers.action.run', [$c, 'send-text']), ['message' => 'Hi']);
        $this->assertSame('queued', ContactLog::where('customer_id', $c->id)->latest('id')->value('status'));

        $this->travelTo(Carbon::parse('2026-12-05 04:00', 'UTC'));   // 10 PM Central
        $camp = Campaign::where('channel', 'SMS')->first() ?? Campaign::first();
        $camp->update(['channel' => 'SMS', 'message' => 'Hello {{first_name}}', 'cap_days' => 0]);
        $camp->send(true);
        $statuses = ContactLog::where('campaign_id', $camp->id)->whereBetween('created_at', [now()->subMinute(), now()->addMinute()])->pluck('status')->unique()->values()->all();
        $this->assertSame(['held'], $statuses);
    }

    public function test_urgent_texts_go_out_at_any_hour(): void
    {
        $c = $this->customer();
        $this->travelTo(Carbon::parse('2026-12-05 08:00', 'UTC'));   // 2 AM Central
        $csr = User::where('email', 'csr@example.com')->first();
        $this->actingAs($csr)->get(route('corral.customers.action', [$c, 'send-text']))->assertSee('Urgent, send now: Outage');
        $this->post(route('corral.customers.action.run', [$c, 'send-text']), ['message' => 'Power is out in your area; crews are on the way.', 'urgency' => 'outage'])->assertRedirect();
        $t = ContactLog::where('customer_id', $c->id)->latest('id')->first();
        $this->assertSame(['queued', 'outage', null], [$t->status, $t->urgency, $t->send_after]);
        $this->get(route('corral.sms.show', $t))->assertSee('Urgent: Outage');

        // From the SMS page too; a made-up reason isn't accepted
        $this->post(route('corral.sms.send'), ['account' => $c->account, 'message' => 'New sign-in to your account', 'urgency' => 'security'])->assertRedirect();
        $this->assertSame('queued', ContactLog::where('customer_id', $c->id)->latest('id')->value('status'));
        $this->post(route('corral.sms.send'), ['account' => $c->account, 'message' => 'x', 'urgency' => 'whenever'])->assertSessionHasErrors('urgency');

        // Routine at the same hour is still held
        $this->post(route('corral.customers.action.run', [$c, 'send-text']), ['message' => 'Your bill is ready', 'urgency' => ''])->assertRedirect();
        $this->assertSame('held', ContactLog::where('customer_id', $c->id)->latest('id')->value('status'));

        // An urgent text campaign sends to everyone right away
        $camp = Campaign::where('channel', 'SMS')->first() ?? Campaign::first();
        $camp->update(['channel' => 'SMS', 'message' => 'Storm outage update', 'cap_days' => 0, 'urgency' => 'outage']);
        $camp->send(true);
        $this->assertSame(['queued'], ContactLog::where('campaign_id', $camp->id)->whereBetween('created_at', [now()->subMinute(), now()->addMinute()])->pluck('status')->unique()->values()->all());
    }

    public function test_customer_and_staff_can_set_the_customers_own_text_window(): void
    {
        $c = $this->customer();
        $this->post(route('myaccount.login.test', $c));
        $this->get(route('myaccount.profile'))->assertSee('Text Messages');
        $this->put(route('myaccount.text-hours'), ['start' => 12, 'end' => 10])->assertSessionHasErrors('end');
        $this->put(route('myaccount.text-hours'), ['start' => 6, 'end' => 10])->assertSessionHasErrors('start');   // earlier than 8 AM
        $this->put(route('myaccount.text-hours'), ['start' => 12, 'end' => 17])->assertRedirect();
        $c->refresh();
        $this->assertSame([12, 17], TextHours::window($c));
        $this->assertFalse(TextHours::open($c, Carbon::parse('2026-12-05 16:00', 'UTC')));   // 10 AM Central: before their noon
        $this->assertTrue(TextHours::open($c, Carbon::parse('2026-12-05 19:00', 'UTC')));    // 1 PM Central
        $this->assertSame('2026-12-05 18:00', TextHours::nextOpen($c, Carbon::parse('2026-12-05 16:00', 'UTC'))->format('Y-m-d H:i'));

        // Staff change it from Corral
        $this->actingAs(User::where('email', 'csr@example.com')->first(), 'web')->get(route('corral.customers.show', $c))->assertSee('12 PM – 5 PM their time');
        $this->get(route('corral.customers.action', [$c, 'text-hours']))->assertOk()->assertSee('Text Messages')->assertSee('Save Text Times');
        $this->post(route('corral.customers.action.run', [$c, 'text-hours']), ['start' => 10, 'end' => 19])->assertRedirect();
        $this->assertSame([10, 19], TextHours::window($c->fresh()));

        // At least 5 hours, from staff and from My Account
        $this->post(route('corral.customers.action.run', [$c, 'text-hours']), ['start' => 10, 'end' => 11])->assertSessionHasErrors('end');
        $this->post(route('corral.customers.action.run', [$c, 'text-hours']), ['start' => 10, 'end' => 14])->assertSessionHasErrors('end');
        $this->assertSame([10, 19], TextHours::window($c->fresh()));
        $this->assertNotContains('payment', array_keys(config('corral.text_hours.urgent')));
    }

    public function test_customer_window_must_be_five_hours(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($c, 'customer')->put(route('myaccount.text-hours'), ['start' => 9, 'end' => 10])->assertSessionHasErrors('end');
        $this->put(route('myaccount.text-hours'), ['start' => 9, 'end' => 14])->assertSessionHasNoErrors();
        $this->assertSame([9, 14], TextHours::window($c->fresh()));
        $this->get(route('myaccount.profile'))->assertSeeInOrder(['Save Text Times', 'Urgent texts'])->assertDontSee('payment problem');
    }
}
