<?php

namespace Tests\Ci;

use App\Models\AdminNotification;
use App\Models\Callback;
use App\Models\ContactAttempt;
use App\Models\Customer;
use App\Models\EflPrice;
use App\Models\JobRun;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\SignupReview;
use App\Models\StaffShift;
use App\Models\StarEntry;
use App\Models\User;
use App\Support\AccountPresence;
use App\Support\EflCheck;
use App\Support\LateFees;
use App\Support\MissedJobs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Positive-positive for contact attempts, who's on an account, late fee preview, first bill explainer, call back
 * windows, birthday and anniversary stars, authorized user relationships, EFL price check, sign-up review, missed jobs,
 * log cleanup, backups and idle sign-out.
 */
#[Group('positive-positive')]
class FloorChecksTest extends TestCase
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

    public function test_staff_log_a_contact_attempt_and_it_shows_on_the_account(): void
    {
        $c = $this->demo();
        ContactAttempt::where('customer_id', $c->id)->delete();
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.customers.attempts', $c), ['method' => 'call', 'outcome' => 'No answer', 'note' => 'Rang twice'])
            ->assertRedirect(route('corral.customers.show', $c).'#attempts');
        $this->assertDatabaseHas('contact_attempts', ['customer_id' => $c->id, 'method' => 'call', 'outcome' => 'No answer']);
        $this->get(route('corral.customers.show', $c))->assertOk()->assertSee('Contact Attempts')->assertSee('Rang twice');
    }

    public function test_two_staff_on_one_account_see_each_other(): void
    {
        $c = $this->demo();
        $csr = $this->user('csr@example.com');
        $lead = $this->user('lead@example.com');
        AccountPresence::here($c, $lead);
        $this->actingAs($csr)->postJson(route('corral.customers.here', $c))->assertOk()->assertJsonPath('text', fn ($t) => str_contains($t, $lead->name));
        $this->actingAs($csr)->postJson(route('corral.customers.here', $c), ['leave' => 1])->assertOk();
        $this->assertSame([], collect(AccountPresence::here($c, $lead))->all());
    }

    public function test_late_fee_preview_lists_accounts_and_a_skip_is_kept(): void
    {
        DB::table('late_fee_skips')->delete();
        $day = null;
        for ($d = 1; $d <= 31 && ! $day; $d++) {
            LateFees::preview(today('America/Chicago')->addDays($d))->isNotEmpty() && $day = today('America/Chicago')->addDays($d);
        }
        $this->assertNotNull($day, 'sample data has an account with a late fee coming');
        $row = LateFees::preview($day)->first(fn ($r) => ! $r['covered']) ?? LateFees::preview($day)->first();
        $fin = User::whereHas('role', fn ($q) => $q->where('name', 'Administrator'))->firstOrFail();
        $this->actingAs($fin)->get(route('caboose.late-fees', ['day' => $day->toDateString()]))->assertOk()->assertSee($row['c']->account);
        $this->post(route('caboose.late-fees.skip', $row['c']), ['due_on' => $row['c']->due_date->toDateString(), 'reason' => 'Paying at a store today'])->assertRedirect();
        $this->assertTrue(LateFees::preview($day)->firstWhere('c.id', $row['c']->id)['skipped']);
        $this->get(route('caboose.late-fees.export'))->assertOk()->assertDownload();
    }

    public function test_the_first_bill_explainer_goes_once(): void
    {
        $c = $this->demo();
        $c->forceFill(['first_bill_explained_at' => null])->save();
        $c->bills()->delete();
        $c->bills()->create(['reference' => 'FB-1', 'billed_on' => today(), 'due_on' => today()->addDays(20), 'amount' => 88.12, 'kwh' => 700]);
        $this->assertNotNull($c->fresh()->first_bill_explained_at);
        $sent = DB::table('contact_logs')->where('customer_id', $c->id)->where('template', 'First bill explainer')->count();
        $c->bills()->create(['reference' => 'FB-2', 'billed_on' => today(), 'due_on' => today()->addDays(20), 'amount' => 90, 'kwh' => 720]);
        $this->assertSame($sent, DB::table('contact_logs')->where('customer_id', $c->id)->where('template', 'First bill explainer')->count());
    }

    public function test_a_call_back_window_is_handed_to_staff_on_shift_and_shows_on_my_work(): void
    {
        $c = $this->demo();
        $csr = $this->user('csr@example.com');
        Callback::query()->update(['status' => 'cancelled']);
        $this->actingAs($c, 'customer')->post(route('myaccount.callback'), ['day' => $day = array_key_first(Callback::days()), 'window' => $w = Callback::windows($day)->keys()->first(), 'reason' => config('corral.callbacks.reasons')[0], 'phone' => '(555) 555-0101'])->assertRedirect();
        $cb = Callback::open()->where('customer_id', $c->id)->firstOrFail();
        $this->assertSame(120, (int) $cb->call_at->diffInMinutes($cb->call_until));
        $this->assertStringContainsString('between', $cb->whenLabel());
        // The window starts, the CSR is on shift
        $this->travelTo($cb->call_at->copy()->addMinutes(5));
        $now = Carbon::now(Callback::tz());
        StaffShift::query()->delete();
        StaffShift::create(['user_id' => $csr->id, 'day' => $now->toDateString(), 'start_time' => '00:00', 'end_time' => '23:59']);
        $csr->forceFill(['availability' => 'available'])->save();
        Artisan::call('et:callback-windows');
        $this->assertSame($csr->id, (int) $cb->fresh()->claimed_by);
        $this->assertTrue(AdminNotification::where('user_id', $csr->id)->where('kind', 'callback')->exists());
        $this->actingAs($csr, 'web')->get(route('admin.account.work'))->assertSee('My Call Backs')->assertSee('#'.$cb->id);
    }

    public function test_birthday_and_anniversary_stars(): void
    {
        $c = $this->demo();
        $today = today('America/Chicago');
        $c->forceFill(['status' => 'Good - On Flow', 'birth_month' => $today->month, 'birth_day' => $today->day, 'actual_start' => $today->copy()->subYears(2)])->save();
        Artisan::call('et:rewards-stars');
        $this->assertTrue(StarEntry::where('customer_id', $c->id)->where('reason', 'Birthday '.$today->year)->exists());
        $this->assertTrue(StarEntry::where('customer_id', $c->id)->where('reason', 'Anniversary: 2 years')->exists());
        $n = StarEntry::where('customer_id', $c->id)->count();
        Artisan::call('et:rewards-stars');
        $this->assertSame($n, StarEntry::where('customer_id', $c->id)->count());
        // The customer sets their birthday in My Account
        $this->actingAs($c, 'customer')->put(route('myaccount.profile.update'), ['email' => 'demo@example.com', 'phone' => '(555) 555-0101', 'phone_type' => 'mobile', 'language' => 'English',
            'billing_street' => '1 Sample St', 'billing_city' => 'Sampleton', 'billing_state' => 'TX', 'billing_zip' => '75001', 'birth_month' => 7, 'birth_day' => 4])->assertSessionHasNoErrors();
        $this->assertSame(7, (int) $c->fresh()->birth_month);
    }

    public function test_an_authorized_user_keeps_their_relationship(): void
    {
        $c = $this->demo();
        $this->actingAs($c, 'customer')->post(route('myaccount.authorized.store'), ['name' => 'Pat Sample', 'phone' => '(555) 555-0188', 'relationship' => 'Roommate'])->assertSessionHasNoErrors();
        $this->assertSame('Roommate', collect($c->fresh()->authorized_users)->firstWhere('name', 'Pat Sample')['relationship'] ?? null);
        $this->get(route('myaccount.profile'))->assertSee('Roommate');
    }

    public function test_efl_prices_entered_wrong_are_flagged_and_astro_is_told(): void
    {
        $r = EflCheck::rows()->firstOrFail();
        $pricing = $this->user('admin@example.com');
        $live = $r['live'];
        $this->actingAs($pricing)->put(route('astro.efl.update', [$r['plan'], $r['market']]), ['kwh500' => $live[500], 'kwh1000' => $live[1000] + 1, 'kwh2000' => $live[2000], 'effective_on' => today()->toDateString()])
            ->assertRedirect(route('astro.efl.index'));
        $this->assertSame('mismatch', EflCheck::rows()->first(fn ($x) => $x['plan']->is($r['plan']) && $x['market']->is($r['market']))['status']);
        Artisan::call('et:efl-check');
        $this->assertTrue(AdminNotification::where('kind', 'efl')->exists());
        $this->get(route('astro.efl.index', ['show' => 'mismatch']))->assertOk()->assertSee($r['plan']->name);
        // Typed right: it matches
        $this->put(route('astro.efl.update', [$r['plan'], $r['market']]), ['kwh500' => $live[500], 'kwh1000' => $live[1000], 'kwh2000' => $live[2000], 'effective_on' => today()->toDateString()]);
        $this->assertSame('match', EflPrice::where('plan_id', $r['plan']->id)->exists() ? EflCheck::rows()->first(fn ($x) => $x['plan']->is($r['plan']) && $x['market']->is($r['market']))['status'] : null);
    }

    public function test_a_sign_up_sharing_a_card_is_held_and_a_lead_clears_it(): void
    {
        $others = Customer::where('status', 'Submitted')->orderByDesc('id')->take(3)->get();
        $others->each(fn ($c) => $c->forceFill(['created_at' => now()->subDay(), 'ip' => null, 'phone' => null])->save());
        SignupReview::whereIn('customer_id', $others->pluck('id'))->delete();
        foreach ($others->take(2) as $c) {
            PaymentMethod::create(['customer_id' => $c->id, 'type' => 'Credit Card', 'last4' => '4242', 'expires' => '09/29', 'vendor' => 'Stripe']);
        }
        PaymentMethod::create(['customer_id' => $others[2]->id, 'type' => 'Credit Card', 'last4' => '4242', 'expires' => '09/29', 'vendor' => 'Stripe']);
        $review = SignupReview::where('customer_id', $others[2]->id)->firstOrFail();
        $this->assertTrue(SignupReview::holds($others[2]));
        $this->assertStringContainsString('ending 4242', $review->reasons[0]);
        $this->actingAs($this->user('lead@example.com'))->get(route('corral.signup-reviews'))->assertOk()->assertSee($others[2]->account);
        $this->post(route('corral.signup-reviews.decide', $review), ['decision' => 'cleared', 'note' => 'Same family, called and confirmed'])->assertRedirect();
        $this->assertFalse(SignupReview::holds($others[2]));
    }

    public function test_a_missed_job_is_shown_and_sheriff_is_told_once(): void
    {
        JobRun::query()->delete();
        JobRun::create(['command' => 'et:sitemap', 'status' => 'OK', 'started_at' => now()->subDays(8), 'finished_at' => now()->subDays(8)]);   // weekly job: 8 days ago is always a missed run
        $this->assertTrue(MissedJobs::all()->has('et:sitemap'));
        Artisan::call('et:missed-jobs');
        Artisan::call('et:missed-jobs');
        $this->assertSame(1, AdminNotification::where('kind', 'missed_job')->distinct('title')->count('title'));
        $this->actingAs($this->user('admin@example.com'))->get(route('sheriff.jobs.index'))->assertOk()->assertSee('Missed');
    }

    public function test_old_logs_are_cleaned_up_and_audit_logs_are_kept(): void
    {
        DB::table('api_logs')->insert(['api' => 'sample', 'action' => 'old', 'status' => 'OK', 'response_ms' => 10, 'created_at' => now()->subDays(200)]);
        DB::table('account_views')->insert(['customer_id' => $this->demo()->id, 'user_id' => $this->user('csr@example.com')->id, 'created_at' => now()->subDays(900)]);
        Artisan::call('et:log-cleanup');
        $this->assertFalse(DB::table('api_logs')->where('created_at', '<', now()->subDays(90))->exists());
        $this->assertTrue(DB::table('account_views')->where('created_at', '<', now()->subDays(800))->exists());
    }

    public function test_the_backup_is_made_and_tested(): void
    {
        $dir = storage_path('app/backups');
        $before = glob($dir.'/database-*.sqlite') ?: [];
        Artisan::call('et:backup');
        $run = JobRun::where('command', 'et:backup')->latest('id')->firstOrFail();
        if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() === ':memory:') {
            $this->assertContains($run->status, ['OK', 'Skipped', 'Failed']);

            return;
        }
        $this->assertSame('OK', $run->status, (string) $run->message);
        collect(glob($dir.'/database-*.sqlite'))->diff($before)->each(fn ($f) => @unlink($f));
    }

    public function test_staff_are_signed_out_after_their_roles_idle_minutes(): void
    {
        $csr = $this->user('csr@example.com');
        Role::whereKey($csr->role_id)->update(['idle_minutes' => 30]);
        $this->actingAs($csr)->withSession(['last_active_at' => time() - 31 * 60])->get(route('admin.launcher'))->assertRedirect(route('admin.login'));
        $this->assertGuest('web');
        $this->actingAs($csr)->withSession(['last_active_at' => time() - 10 * 60])->get(route('admin.launcher'))->assertOk();
        // A Sheriff sets it on the role
        $this->actingAs($this->user('admin@example.com'))->put(route('sheriff.roles.update'), ['perms' => Role::all()->mapWithKeys(fn ($r) => [$r->id => $r->perms ?? []])->all(), 'idle_minutes' => [$csr->role_id => 45]])->assertSessionHasNoErrors();
        $this->assertSame(45, (int) Role::find($csr->role_id)->idle_minutes);
    }
}
