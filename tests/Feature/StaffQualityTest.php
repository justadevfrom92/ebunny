<?php

namespace Tests\Feature;

use App\Models\CallReview;
use App\Models\Customer;
use App\Models\EsiidHold;
use App\Models\LedgerEntry;
use App\Models\MeterPhoto;
use App\Models\Phonecall;
use App\Models\RangerAgent;
use App\Models\SupportTicket;
use App\Models\TrainingItem;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\EsiidConflicts;
use App\Support\MoneyAudit;
use App\Support\Renewals;
use App\Support\SourceRoi;
use App\Support\WeeklyKpis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StaffQualityTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    public function test_auto_assign_by_topic_and_workload(): void
    {
        $morgan = User::where('name', 'Morgan Placeholder')->firstOrFail();
        RangerAgent::where('user_id', '!=', $morgan->id)->update(['topics' => json_encode(['outage'])]);
        RangerAgent::where('user_id', $morgan->id)->update(['topics' => json_encode(['billing'])]);
        $t = SupportTicket::create(['name' => 'Sample Person', 'email' => 'sample@example.com', 'subject' => 'Bill question', 'topic' => 'billing', 'channel' => 'My Account', 'status' => 'new', 'priority' => 'normal', 'last_activity_at' => now()]);
        $this->artisan('et:ticket-auto-assign')->assertSuccessful();
        $this->assertSame($morgan->id, $t->fresh()->assigned_to);
        $this->assertNotNull($t->fresh()->auto_assigned_at);

        config(['corral.tickets.max_open' => 0]);
        $t2 = SupportTicket::create(['name' => 'Sample Person', 'email' => 'sample@example.com', 'subject' => 'Another', 'topic' => 'billing', 'channel' => 'My Account', 'status' => 'new', 'priority' => 'normal', 'last_activity_at' => now()]);
        $this->artisan('et:ticket-auto-assign')->expectsOutputToContain('left in Unassigned')->assertSuccessful();
        $this->assertNull($t2->fresh()->assigned_to);

        // Topics are saved from the team member page
        $agent = RangerAgent::where('user_id', $morgan->id)->first();
        $this->actingAs($this->admin())->patch(route('ranger.team.update', $agent), ['topics_sent' => 1, 'topics' => ['plan', 'rewards']])->assertRedirect();
        $this->assertSame(['plan', 'rewards'], $agent->fresh()->topics);
    }

    public function test_auto_close_waiting_tickets(): void
    {
        $t = SupportTicket::create(['name' => 'Sample Person', 'email' => 'sample@example.com', 'subject' => 'Waiting', 'topic' => 'other', 'channel' => 'My Account', 'status' => 'waiting', 'priority' => 'normal', 'last_activity_at' => now()->subDays(8)]);
        $this->artisan('et:ticket-auto-close')->assertSuccessful();
        $t->refresh();
        $this->assertSame('solved', $t->status);
        $this->assertNotNull($t->auto_closed_at);
        $this->assertTrue($t->messages()->where('author', 'agent')->where('body', 'like', '%reply here%')->exists());
    }

    public function test_ticket_shows_account_notes_and_satisfaction_by_topic(): void
    {
        $t = SupportTicket::whereNotNull('customer_id')->firstOrFail();
        $t->customer->notes()->create(['author' => 'Sample Staff', 'category' => 'Billing', 'action' => 'Balance Inquiry', 'body' => 'Asked about the November balance.']);
        $this->actingAs($this->admin())->get(route('ranger.tickets.show', $t))->assertOk()->assertSee('Account Notes')->assertSee('Asked about the November balance.');
        $this->get(route('ranger.satisfaction'))->assertOk()->assertSee('By Topic');
    }

    public function test_training_checklist(): void
    {
        $morgan = User::where('name', 'Morgan Placeholder')->firstOrFail();
        $lead = User::where('name', 'Taylor Demoson')->firstOrFail();
        $item = TrainingItem::orderBy('sort')->get()->last();
        $this->actingAs($morgan)->get(route('admin.training'))->assertOk()->assertSee('My Training')->assertSee($item->title);
        $this->post(route('admin.training.toggle', $item))->assertRedirect();
        $this->assertNotNull(DB::table('training_progress')->where('user_id', $morgan->id)->where('training_item_id', $item->id)->value('done_at'));
        $this->post(route('admin.training.sign-off', [$item, $morgan]))->assertForbidden();
        $this->actingAs($lead)->post(route('admin.training.sign-off', [$item, $morgan]))->assertRedirect();
        $this->assertNotNull(DB::table('training_progress')->where('user_id', $morgan->id)->where('training_item_id', $item->id)->value('signed_off_at'));
        $this->actingAs($morgan)->post(route('admin.training.toggle', $item))->assertForbidden();
        $this->actingAs($lead)->get(route('admin.training', ['person' => $morgan->id]))->assertOk()->assertSee('Training: '.$morgan->name)->assertSee('Where Everyone Is');
        $this->actingAs($morgan)->get(route('admin.training', ['person' => $lead->id]))->assertForbidden();
    }

    public function test_call_review(): void
    {
        $lead = User::where('name', 'Taylor Demoson')->firstOrFail();
        $call = Phonecall::whereNotNull('transcript')->whereNotNull('user_id')->where('user_id', '!=', $lead->id)->whereNotIn('id', CallReview::select('phonecall_id'))->firstOrFail();
        $scores = array_fill_keys(array_keys(config('corral.call_review')), 2);
        $scores['notes'] = 0;
        $this->actingAs($lead)->post(route('corral.calls.review', $call), ['scores' => $scores, 'comment' => 'Log the reason.'])->assertRedirect();
        $r = CallReview::where('phonecall_id', $call->id)->firstOrFail();
        $this->assertEqualsWithDelta(85.7, $r->percent, 0.1);
        $this->get(route('corral.calls.transcript', $call))->assertOk()->assertSee('Quality Review')->assertSee('85.7%');
        $this->get(route('corral.call-reviews'))->assertOk()->assertSee('#'.$call->id);
        $this->actingAs(User::where('email', 'csr@example.com')->firstOrFail())->get(route('corral.call-reviews'))->assertForbidden();
    }

    public function test_weekly_kpis_page_and_email(): void
    {
        Mail::fake();
        $w = WeeklyKpis::week(now()->subWeek());
        $this->assertArrayHasKey('calls', $w);
        $this->actingAs($this->admin())->get(route('corral.kpis'))->assertOk()->assertSee('Weekly KPIs')->assertSee('Phone calls');
        $this->artisan('et:weekly-kpis')->expectsOutputToContain('Sent to')->assertSuccessful();
    }

    public function test_money_audit(): void
    {
        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $c = Customer::firstOrFail();
        $e = LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'credit', 'amount' => 17.25, 'description' => 'Audit sample credit', 'user_id' => $csr->id]);
        $rows = MoneyAudit::rows(today()->subDay(), today(), $csr->id);
        $this->assertTrue($rows->contains(fn ($r) => $r['ref'] === 'Ledger #'.$e->id && $r['amount'] === -17.25));
        $this->actingAs($this->admin())->get(route('caboose.money-audit', ['staff' => $csr->id]))->assertOk()->assertSee('Audit sample credit');
        $this->get(route('caboose.money-audit', ['download' => 1]))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_plan_recommendation(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $rec = Renewals::recommend($c);
        $this->assertNotNull($rec);
        $this->assertSame($rec['offers']->min('cost'), $rec['offers']->first()['cost']);
        $this->actingAs($c, 'customer')->get(route('myaccount.plan'))->assertOk()->assertSee('Best Plan for Your Usage')->assertSee($rec['offers']->first()['plan']->name);
    }

    public function test_esiid_conflicts(): void
    {
        $p = Customer::whereIn('status', EsiidConflicts::PENDING)->whereNotNull('esiid')->whereNotIn('esiid', EsiidHold::select('esiid'))->firstOrFail();
        $this->actingAs($this->admin())->post(route('corral.esiid-holds.store'), ['esiid' => $p->esiid, 'reason' => 'Tampering hold', 'placed_on' => today()->toDateString()])->assertRedirect();
        $this->assertTrue(EsiidConflicts::for($p)->contains('kind', 'hold'));
        $this->artisan('et:esiid-conflicts')->assertSuccessful();
        $this->assertTrue(WorkItem::where('queue', 'esiid-conflicts')->where('customer_id', $p->id)->exists());
        $this->get(route('corral.esiid-conflicts'))->assertOk()->assertSee($p->account)->assertSee('Tampering hold');
        $this->post(route('corral.esiid-holds.release', EsiidHold::where('esiid', $p->esiid)->first()))->assertRedirect();
        $this->assertFalse(EsiidConflicts::for($p)->contains('kind', 'hold'));
    }

    public function test_meter_photo_from_my_account(): void
    {
        Storage::fake('local');
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($c, 'customer')->post(route('myaccount.meter-photo'), ['reading' => 51234, 'taken_on' => today()->toDateString(), 'photo' => UploadedFile::fake()->image('meter.jpg')])->assertRedirect();
        $p = MeterPhoto::where('customer_id', $c->id)->latest('id')->firstOrFail();
        $this->assertSame(51234, $p->reading);
        $this->assertTrue(WorkItem::where('queue', 'meter-photos')->where('customer_id', $c->id)->whereNull('resolved_at')->exists());
        $this->actingAs($this->admin(), 'web')->get(route('corral.meter-photos.show', $p))->assertOk()->assertSee('51,234 kWh');
        $this->get(route('corral.meter-photos.image', $p))->assertOk();
        $this->post(route('corral.meter-photos.review', $p), ['status' => 'matches'])->assertRedirect();
        $this->assertSame('matches', $p->fresh()->status);
        $this->assertFalse(WorkItem::where('queue', 'meter-photos')->where('customer_id', $c->id)->whereNull('resolved_at')->exists());
        $this->actingAs($c, 'customer')->get(route('myaccount.insights'))->assertOk()->assertSee('Checked: matches our reads');
    }

    public function test_source_roi(): void
    {
        $this->actingAs($this->admin())->post(route('caboose.source-roi.spend'), ['msid' => '52001', 'month' => now()->format('Y-m'), 'amount' => 1000])->assertRedirect();
        $row = SourceRoi::table(12)->firstWhere('msid', '52001');
        $this->assertGreaterThanOrEqual(1000, $row['spend']);
        $this->get(route('caboose.source-roi'))->assertOk()->assertSee('Source ROI')->assertSee('52001');
        $this->post(route('caboose.source-roi.spend'), ['msid' => '99999', 'month' => now()->format('Y-m'), 'amount' => 5])->assertSessionHasErrors('msid');
    }
}
