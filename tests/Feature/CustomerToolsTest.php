<?php

namespace Tests\Feature;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\CustomerSignIn;
use App\Models\MeterRead;
use App\Support\BillShock;
use App\Support\UsageSpikes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class CustomerToolsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_dashboard_shows_the_next_bill_estimate(): void
    {
        $c = Customer::whereHas('bills')->get()->first(fn ($c) => BillShock::project($c));
        $p = BillShock::project($c);
        $this->actingAs($c, 'customer')->get(route('myaccount.dashboard'))->assertOk()->assertSee('Next Bill Estimate')->assertSee('$'.number_format($p['projected'], 2))->assertSee(number_format($p['kwh']).' kWh');

        // No estimate when the last bill is more than a period old
        $c->bills()->update(['billed_on' => today()->subMonths(6), 'period_end' => today()->subMonths(6)->subDay()]);
        $this->assertNull(BillShock::project($c->fresh()));
    }

    public function test_high_usage_day_alert(): void
    {
        $c = Customer::where('status', 'Good - On Flow')->where('spike_alert', false)->whereNotNull('phone')->firstOrFail();
        MeterRead::where('customer_id', $c->id)->delete();
        foreach (range(30, 1) as $ago) {
            MeterRead::create(['customer_id' => $c->id, 'read_on' => today()->subDays($ago), 'kwh' => 20]);
        }
        MeterRead::create(['customer_id' => $c->id, 'read_on' => today(), 'kwh' => 30]);
        $this->assertNull(UsageSpikes::check($c), '1.5× is not a spike');
        MeterRead::where('customer_id', $c->id)->where('read_on', today())->update(['kwh' => 55]);
        $s = UsageSpikes::check($c);
        $this->assertSame([55.0, 20.0, 2.8], [$s['kwh'], $s['usual'], $s['times']]);

        $this->assertNull(UsageSpikes::due($c), 'not turned on');
        $this->actingAs($c, 'customer')->put(route('myaccount.usage-alerts'), ['usage_alert_kwh' => 1200, 'usage_alert_channel' => 'email', 'spike_alert' => 1])->assertRedirect();
        $this->assertTrue($c->fresh()->spike_alert);
        $this->artisan('et:usage-spikes')->expectsOutputToContain('1 high-usage day alert sent')->assertSuccessful();
        $this->assertTrue(ContactLog::where('customer_id', $c->id)->where('template', 'High usage day')->where('body', 'like', '%55 kWh%')->exists());
        $this->artisan('et:usage-spikes')->expectsOutputToContain('No high-usage days')->assertSuccessful();
    }

    public function test_sign_in_history_and_sign_out_other_devices(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $sid = str_repeat('a', 40);   // one browser: the same session on every request
        $this->withCookie(config('session.cookie'), $sid);
        $this->actingAs($c, 'customer')->get(route('myaccount.profile'))->assertOk()->assertSee('Sign-In History')->assertSee('Safari on iPhone')->assertSee('This device');
        $mine = CustomerSignIn::where('session_id', $sid)->firstOrFail();
        $other = CustomerSignIn::create(['customer_id' => $c->id, 'session_id' => 'other-session', 'ip' => '198.51.100.9', 'user_agent' => 'Firefox/120', 'created_at' => now(), 'last_seen_at' => now()]);
        DB::table('sessions')->insert(['id' => 'other-session', 'user_id' => null, 'ip_address' => '198.51.100.9', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->post(route('myaccount.sign-out-others'))->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Signed out'));
        $this->assertNotNull($other->fresh()->signed_out_at);
        $this->assertNull($mine->fresh()->signed_out_at, 'this device stays signed in');
        $this->assertFalse(DB::table('sessions')->where('id', 'other-session')->exists());

        // A session signed out from elsewhere ends on its next page
        $mine->update(['signed_out_at' => now()]);
        $this->get(route('myaccount.dashboard'))->assertRedirect(route('myaccount.login'));
        $this->assertGuest('customer');
    }

    public function test_customer_downloads_their_data(): void
    {
        $c = Customer::whereHas('bills')->whereHas('payments')->firstOrFail();
        $res = $this->actingAs($c, 'customer')->get(route('myaccount.data-download'))->assertOk()->assertHeader('Content-Type', 'application/zip');
        $path = tempnam(sys_get_temp_dir(), 't');
        file_put_contents($path, $res->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();
        $this->assertEqualsCanonicalizing(['account.csv', 'bills.csv', 'payments.csv', 'usage.csv', 'plans.csv', 'messages.csv', 'sign-ins.csv', 'README.txt'], $names);
        $this->assertStringContainsString($c->account, $zip->getFromName('account.csv'));
        $this->assertSame($c->bills()->count() + 1, substr_count(trim($zip->getFromName('bills.csv')), "\n") + 1);
        $this->assertStringNotContainsString('ssn', strtolower($zip->getFromName('account.csv')));
        $zip->close();
        @unlink($path);
        $this->assertTrue($c->notes()->where('body', 'Downloaded their account data from My Account.')->exists());
    }
}
