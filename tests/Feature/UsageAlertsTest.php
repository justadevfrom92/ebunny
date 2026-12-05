<?php

namespace Tests\Feature;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\MeterRead;
use App\Support\UsageAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Usage alerts: a customer on pace to pass their monthly kWh limit gets one text or email that month. */
class UsageAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** A customer with 10 days of 50 kWh this month (on pace for 1,500 in a 30-day month) and a limit. */
    private function customer(int $limit, string $channel = 'sms'): Customer
    {
        $this->travelTo(Carbon::parse('2026-11-10 18:00', 'UTC'));   // noon Central, inside text hours
        $c = Customer::whereDoesntHave('flags', fn ($q) => $q->where('flag', 'VIP - Friends & Family'))->firstOrFail();
        MeterRead::where('customer_id', $c->id)->delete();
        foreach (range(1, 10) as $d) {
            MeterRead::create(['customer_id' => $c->id, 'read_on' => '2026-11-'.str_pad((string) $d, 2, '0', STR_PAD_LEFT), 'kwh' => 50]);
        }
        $c->forceFill(['usage_alert' => true, 'usage_alert_kwh' => $limit, 'usage_alert_channel' => $channel, 'usage_alerted_on' => null])->saveQuietly();

        return $c->fresh();
    }

    public function test_projection_and_one_alert_a_month(): void
    {
        $c = $this->customer(1200);
        $this->assertSame(['used' => 500.0, 'days' => 10, 'month_days' => 30, 'projected' => 1500], UsageAlerts::month($c));
        $this->assertTrue(UsageAlerts::due($c));

        $this->artisan('et:usage-alerts')->assertSuccessful();
        $t = ContactLog::where('customer_id', $c->id)->where('template', 'Usage alert')->latest('id')->first();
        $this->assertSame('SMS', $t->channel);
        $this->assertStringContainsString('on pace for about 1,500 kWh', $t->body);
        $this->assertTrue($c->notes()->where('action', 'Usage Alert')->exists());

        $this->artisan('et:usage-alerts');   // not again this month
        $this->assertSame(1, ContactLog::where('customer_id', $c->id)->where('template', 'Usage alert')->count());
    }

    public function test_under_the_limit_or_turned_off_sends_nothing(): void
    {
        $c = $this->customer(2000);
        $this->assertFalse(UsageAlerts::due($c));
        $c->forceFill(['usage_alert' => false, 'usage_alert_kwh' => 500])->saveQuietly();
        $this->artisan('et:usage-alerts');
        $this->assertSame(0, ContactLog::where('customer_id', $c->id)->where('template', 'Usage alert')->count());
    }

    public function test_customer_sets_it_in_my_account_and_email_works(): void
    {
        $c = $this->customer(1000, 'email');
        $this->post(route('myaccount.login.test', $c));
        $this->get(route('myaccount.profile'))->assertOk()->assertSee('Usage Alerts')->assertSee('on pace for about');
        $this->put(route('myaccount.usage-alerts'), ['usage_alert' => 1, 'usage_alert_kwh' => 1300, 'usage_alert_channel' => 'email'])->assertRedirect();
        $this->assertSame([true, 1300, 'email'], [$c->fresh()->usage_alert, $c->fresh()->usage_alert_kwh, $c->fresh()->usage_alert_channel]);
        $this->artisan('et:usage-alerts');
        $this->assertSame('Email', ContactLog::where('customer_id', $c->id)->where('template', 'Usage alert')->value('channel'));
    }
}
