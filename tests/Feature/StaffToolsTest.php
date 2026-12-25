<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\ExportLog;
use App\Models\ExportSchedule;
use App\Models\Note;
use App\Models\SavedSearch;
use App\Models\SharedLoginAlert;
use App\Models\User;
use App\Support\ScheduledExports;
use App\Support\Scorecards;
use App\Support\StaffWatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StaffToolsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $who): User
    {
        return User::where('email', $who.'@example.com')->firstOrFail();
    }

    public function test_quiet_hours_hold_notifications_until_they_end(): void
    {
        $u = $this->user('lead');
        $u->update(['quiet_start' => 18, 'quiet_end' => 8]);
        $this->travelTo(Carbon::parse('2027-02-10 22:30', 'America/Chicago'));
        AdminNotification::notify($u, 'follow-up', 'Held one');
        AdminNotification::notify($u, 'security', 'Urgent one');
        $arrived = $u->adminNotifications()->pluck('title')->all();
        $this->assertContains('Urgent one', $arrived, 'security comes through');
        $this->assertNotContains('Held one', $arrived, 'held until quiet hours end');
        $this->assertSame('2027-02-11 08:00', AdminNotification::where('title', 'Held one')->value('created_at')->setTimezone('America/Chicago')->format('Y-m-d H:i'));

        $this->travelTo(Carbon::parse('2027-02-11 08:01', 'America/Chicago'));
        $this->assertContains('Held one', $u->adminNotifications()->pluck('title')->all());

        $this->travelTo(Carbon::parse('2027-02-11 12:00', 'America/Chicago'));
        $this->assertNull($u->fresh()->quietUntil());

        $this->actingAs($u, 'web')->put(route('admin.settings.quiet'), ['quiet' => 1, 'quiet_start' => 20, 'quiet_end' => 20])->assertSessionHasErrors('quiet_end');
        $this->put(route('admin.settings.quiet'), ['quiet' => 1, 'quiet_start' => 21, 'quiet_end' => 6])->assertSessionHas('status', 'Quiet hours: 9 PM to 6 AM Central.');
        $this->put(route('admin.settings.quiet'), [])->assertSessionHas('status', 'Quiet hours off.');
        $this->assertNull($u->fresh()->quiet_start);
    }

    public function test_scheduled_search_export_is_emailed_as_csv_when_due(): void
    {
        Mail::fake();
        $csr = $this->user('csr');
        $search = SavedSearch::create(['user_id' => $csr->id, 'name' => 'Main account', 'filters' => ['q' => '1219000000']]);
        $this->travelTo(Carbon::parse('2027-03-08 06:30', 'America/Chicago'));   // a Monday
        $this->actingAs($csr, 'web')->post(route('admin.scheduled-exports.store'), ['name' => 'Weekly main', 'what' => 'search:'.$search->id, 'frequency' => 'weekly', 'weekday' => 1, 'hour' => 7, 'email' => 'me@example.com'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Every Monday at 7 AM Central') && str_contains($s, 'Mon 3/8 7:00 AM'));
        $s = ExportSchedule::where('name', 'Weekly main')->sole();
        $this->assertFalse($s->isDue());

        $this->travelTo(Carbon::parse('2027-03-08 07:02', 'America/Chicago'));
        $this->assertTrue($s->fresh()->isDue());
        $this->artisan('et:scheduled-exports')->assertSuccessful();
        $s->refresh();
        $this->assertSame(1, $s->last_rows);
        $this->assertFalse($s->isDue(), 'not again until next Monday');
        $this->assertTrue(ExportLog::where('user_id', $csr->id)->where('route', 'scheduled-export')->where('file', 'main-account-2027-03-08.csv')->exists());

        // Someone else's saved search can't be used
        $other = SavedSearch::create(['user_id' => $this->user('lead')->id, 'name' => 'Theirs', 'filters' => []]);
        $this->post(route('admin.scheduled-exports.store'), ['name' => 'Nope', 'what' => 'search:'.$other->id, 'frequency' => 'daily', 'hour' => 7, 'email' => 'me@example.com'])->assertStatus(422);
    }

    public function test_csv_holds_the_search_rows(): void
    {
        $csr = $this->user('csr');
        $s = ExportSchedule::create(['user_id' => $csr->id, 'name' => 'X', 'source' => 'search', 'saved_search_id' => SavedSearch::create(['user_id' => $csr->id, 'name' => 'S', 'filters' => ['q' => '1219000000']])->id,
            'frequency' => 'daily', 'hour' => 7, 'email' => 'me@example.com']);
        [$file, $csv, $n] = ScheduledExports::build($s);
        $this->assertSame(1, $n);
        $this->assertStringContainsString('Account', $csv);
        $this->assertStringContainsString('1219000000', $csv);
        $csr->update(['active' => false]);
        $this->assertSame('its owner\'s account is turned off', ScheduledExports::build($s->fresh()));
    }

    public function test_shared_sign_in_is_found_and_told_once_a_day(): void
    {
        $u = $this->user('csr');
        DB::table('sessions')->insert([
            ['id' => 'aaa', 'user_id' => $u->id, 'ip_address' => '203.0.113.5', 'user_agent' => 'Chrome', 'payload' => '', 'last_activity' => now()->subMinutes(3)->timestamp],
            ['id' => 'bbb', 'user_id' => $u->id, 'ip_address' => '198.51.100.9', 'user_agent' => 'Safari', 'payload' => '', 'last_activity' => now()->subMinutes(5)->timestamp],
            ['id' => 'ccc', 'user_id' => $this->user('lead')->id, 'ip_address' => '198.51.100.9', 'user_agent' => 'Safari', 'payload' => '', 'last_activity' => now()->timestamp],
        ]);
        $this->assertSame([$u->id], StaffWatch::shared()->keys()->all());
        $this->artisan('et:shared-logins')->expectsOutputToContain('1 shared sign-in alert sent')->assertSuccessful();
        $this->assertTrue(AdminNotification::where('user_id', $u->id)->where('kind', 'shared-login')->exists());
        $this->assertTrue(AdminNotification::where('user_id', $this->user('admin')->id)->where('title', $u->name.'\'s account is signed in from two places')->exists());
        $this->artisan('et:shared-logins')->expectsOutputToContain('No accounts signed in from two places')->assertSuccessful();
        $this->assertSame(1, SharedLoginAlert::where('user_id', $u->id)->where('created_at', '>=', now()->subMinute())->count());
        $this->actingAs($this->user('admin'), 'web')->get(route('sheriff.shared-logins'))->assertOk()->assertSee('203.0.113.5');
    }

    public function test_unused_accounts_listed_and_turned_off(): void
    {
        $old = User::where('active', true)->whereNotIn('email', ['admin@example.com', 'csr@example.com'])->firstOrFail();
        $old->forceFill(['last_login_at' => now()->subDays(61)])->saveQuietly();
        $this->assertTrue(StaffWatch::unused()->contains('id', $old->id));
        $admin = $this->user('admin');
        $this->actingAs($admin, 'web')->get(route('sheriff.unused-staff'))->assertOk()->assertSee($old->name);
        $this->post(route('sheriff.unused-staff.off'), ['ids' => [$old->id, $admin->id]])->assertSessionHas('status', 'Turned off 1 account: '.$old->name.'.');
        $this->assertFalse($old->fresh()->active);
        $this->artisan('et:unused-staff')->assertSuccessful();
    }

    public function test_scorecards_count_each_persons_work_and_are_for_leads(): void
    {
        $csr = $this->user('csr');
        $this->travelTo(Carbon::parse('2027-04-14 12:00', 'America/Chicago'));
        Note::query()->delete();
        $c = Customer::firstOrFail();
        foreach (range(1, 3) as $i) {
            $c->notes()->create(['user_id' => $csr->id, 'author' => $csr->name, 'body' => 'n'.$i, 'category' => 'Billing']);
        }
        $row = Scorecards::table('today')->firstWhere('user.id', $csr->id);
        $this->assertSame(3, $row['notes']);
        $this->assertSame(3, Scorecards::days($csr, 'week')->firstWhere(fn ($d) => $d['date']->isSameDay(now()->setTimezone('America/Chicago')))['notes']);

        $this->travelBack();
        $this->actingAs($csr, 'web')->get(route('corral.scorecards'))->assertForbidden();
        $this->get(route('corral.customers.index'))->assertDontSee('Staff Scorecards');
        $lead = $this->user('lead');
        $this->actingAs($lead, 'web')->get(route('corral.scorecards', ['period' => 'month']))->assertOk()->assertSee($csr->name);
        $this->get(route('corral.scorecards.show', [$csr, 'period' => 'week']))->assertOk()->assertSee('Day by Day');
    }
}
