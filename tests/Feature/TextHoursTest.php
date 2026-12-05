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
        $statuses = ContactLog::where('campaign_id', $camp->id)->where('created_at', '>=', now()->subMinute())->pluck('status')->unique()->values()->all();
        $this->assertSame(['held'], $statuses);
    }
}
