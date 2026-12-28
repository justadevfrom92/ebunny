<?php

namespace Tests\Ci;

use App\Models\Bill;
use App\Models\BillCheck;
use App\Models\CallCalibration;
use App\Models\Customer;
use App\Models\Phonecall;
use App\Models\Plan;
use App\Models\RangerAgent;
use App\Models\ReportRun;
use App\Models\SupportTicket;
use App\Models\Survey;
use App\Models\TdspFee;
use App\Models\User;
use App\Services\Products;
use App\Support\BillDelivery;
use App\Support\BillingChoices;
use App\Support\Export;
use App\Support\ExportApproval;
use App\Support\Feature;
use App\Support\TicketAutoAssign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Positive-positive for rejected orders, skip AutoPay, delivery charge notices, the export stamp, export approval,
 * help article suggestions, landing pages, sign-up drop-off, feature switches, settings history, estate accounts,
 * bill check, language matching, scoring checks and confirming the email before paperless.
 */
#[Group('positive-positive')]
class OpsRoundTwoTest extends TestCase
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

    public function test_rejected_order_reason_shows_the_fix_and_can_be_marked_resent(): void
    {
        $c = $this->demo();
        $reason = array_key_first(config('corral.rejections'));
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.rejections.store', $c), ['reason' => $reason, 'note' => 'Sample note'])->assertSessionHas('status');
        $r = $c->rejections()->latest('id')->firstOrFail();
        $this->assertSame('open', $r->status);
        $this->assertDatabaseHas('notes', ['customer_id' => $c->id, 'action' => 'Order Rejected']);
        $this->get(route('corral.rejections'))->assertOk()->assertSee($reason)->assertSee(config('corral.rejections.'.$reason));
        $this->get(route('corral.customers.show', $c))->assertOk()->assertSee('How to fix:');
        $this->post(route('corral.rejections.resolve', $r), ['do' => 'resent', 'note' => 'Fixed the unit number'])->assertSessionHas('status');
        $this->assertSame('resent', $r->fresh()->status);
    }

    public function test_customer_can_skip_autopay_for_one_bill_and_undo_it_and_gets_a_due_reminder(): void
    {
        $c = $this->demo();
        $c->forceFill(['bill_due_day' => null, 'due_date' => today()->addDays(20), 'autopay_days_before' => 0, 'due_reminder_days' => 20, 'balance' => 50, 'due_reminded_for' => null])->saveQuietly();
        $this->actingAs($c, 'customer')->get(route('myaccount.methods'))->assertOk()->assertSee('Skip AutoPay for This Bill');
        $this->post(route('myaccount.autopay-skip'))->assertRedirect();
        $this->assertTrue($c->fresh()->autopay_skip_due->isSameDay(BillingChoices::nextDue($c->fresh())));
        $this->get(route('myaccount.methods'))->assertSee('AutoPay is skipped for the bill due');
        // AutoPay customers normally get no due reminder; a skipped bill does
        $c->forceFill(['due_reminder_days' => (int) today()->diffInDays(BillingChoices::nextDue($c->fresh()))])->saveQuietly();
        Artisan::call('et:due-reminders');
        $this->assertDatabaseHas('contact_logs', ['customer_id' => $c->id, 'template' => 'Due date reminder']);
        $this->delete(route('myaccount.autopay-unskip'))->assertRedirect();
        $this->assertNull($c->fresh()->autopay_skip_due);
    }

    public function test_delivery_charge_increase_sends_notices_and_shows_in_astro(): void
    {
        $c = $this->demo();
        $c->forceFill(['status' => config('corral.weather_statuses')[0]])->saveQuietly();
        $now = TdspFee::where('market_id', $c->market_id)->whereDate('effective_on', '<=', today())->orderByDesc('effective_on')->firstOrFail();
        $f = TdspFee::create(['market_id' => $c->market_id, 'per_kwh' => (float) $now->per_kwh + 1, 'per_bill' => (float) $now->per_bill + 1, 'effective_on' => today()->addDays(5)]);
        Artisan::call('et:delivery-change-notices');
        $this->assertDatabaseHas('delivery_charge_notices', ['customer_id' => $c->id, 'tdsp_fee_id' => $f->id]);
        $this->actingAs($this->user('admin@example.com'))->get(route('astro.rate-notices'))->assertOk()->assertSee('Delivery Charge Changes Coming Up')->assertSee('#'.$f->id);
    }

    public function test_exports_carry_who_exported_them(): void
    {
        $admin = $this->user('admin@example.com');
        $this->actingAs($admin);
        $this->assertStringContainsString('Exported by '.$admin->name, Export::build('csv', ['A'], [[1]]));
        $survey = Survey::firstOrFail();
        $res = $this->get(route('rodeo.surveys.export', $survey))->assertOk();
        $this->assertStringContainsString('Exported by '.$admin->name, $res->streamedContent());
    }

    public function test_large_export_waits_for_a_lead_then_downloads(): void
    {
        Storage::disk('local')->put('reports/sample-approval.csv', "a\n1\n");
        $csr = $this->user('csr@example.com');
        $run = ReportRun::create(['user_id' => $csr->id, 'app' => 'corral', 'report' => 'customers', 'title' => 'Customers', 'model' => 'Customer', 'params' => [], 'format' => 'csv',
            'status' => 'done', 'rows' => (int) config('admin.export_approval.rows') + 1, 'file' => 'reports/sample-approval.csv']);
        ExportApproval::check($run);
        $this->assertSame('waiting', $run->fresh()->approval);
        $this->actingAs($this->user('lead@example.com'))->get(route('corral.export-approvals'))->assertOk()->assertSee('#'.$run->id);
        $this->post(route('corral.export-approvals.decide', $run), ['do' => 'approved'])->assertSessionHas('status');
        $this->actingAs($csr)->get(route('admin.files.download', $run))->assertOk();
    }

    public function test_help_articles_are_suggested_while_replying(): void
    {
        $this->actingAs($this->user('admin@example.com'))->getJson(route('ranger.tickets.suggest', ['q' => 'how do I read the EFL label']))
            ->assertOk()->assertJsonFragment(['title' => 'How to Read an EFL']);
    }

    public function test_landing_page_is_made_visited_and_starts_sign_up_with_the_msid(): void
    {
        $this->actingAs($this->user('marketing@example.com'))->post(route('rodeo.landings.store'), ['title' => 'Spring', 'slug' => 'spring-test', 'headline' => 'Spring sample headline',
            'button_text' => 'See Plans', 'msid' => '3001', 'active' => 1])->assertSessionHas('status');
        auth()->logout();
        $this->get('/go/spring-test')->assertOk()->assertSee('Spring sample headline')->assertSee('msid=3001', false);
        $this->assertDatabaseHas('campaign_landings', ['slug' => 'spring-test', 'visits' => 1]);
    }

    public function test_sign_up_steps_are_counted_and_shown_by_week(): void
    {
        DB::table('signup_steps')->delete();
        $this->get('/checkout?msid=3009')->assertOk();
        $this->assertDatabaseHas('signup_steps', ['step' => 'started', 'msid' => '3009']);
        $this->actingAs($this->user('marketing@example.com'))->get(route('rodeo.dropoff'))->assertOk()->assertSee('Opened sign-up')->assertSee('3009');
    }

    public function test_feature_switch_turns_ticket_auto_assign_off_and_is_in_settings_history(): void
    {
        $admin = $this->user('admin@example.com');
        $this->actingAs($admin)->put(route('sheriff.features.update', 'ticket_auto_assign'), ['on' => 0, 'note' => 'Testing the queue'])->assertSessionHas('status');
        Feature::flush();
        $this->assertFalse(Feature::on('ticket_auto_assign'));
        $t = SupportTicket::create(['name' => 'Sample Person', 'email' => 'sample@example.com', 'subject' => 'Bill question', 'topic' => 'billing', 'channel' => 'My Account', 'status' => 'new', 'priority' => 'normal', 'last_activity_at' => now()]);
        $this->assertNull(TicketAutoAssign::assign($t));
        $this->get(route('sheriff.settings-history'))->assertOk()->assertSee('Feature Switch')->assertSee('Ticket auto-assign off');
    }

    public function test_settings_history_shows_old_and_new_values(): void
    {
        $plan = Plan::firstOrFail();
        $old = $plan->name;
        $this->actingAs($this->user('admin@example.com'));
        $plan->update(['name' => 'Sample Renamed Plan']);
        $this->get(route('sheriff.settings-history'))->assertOk()->assertSee($old)->assertSee('Sample Renamed Plan');
    }

    public function test_estate_contact_stops_marketing_and_lists_the_account(): void
    {
        $c = $this->demo();
        $this->actingAs($this->user('csr@example.com'))->put(route('corral.estates.save', $c), ['contact_name' => 'Jamie Sampleford', 'relation' => 'Executor',
            'mail_to' => '200 Example St, Houston, TX 77002', 'passed_on' => today()->subDays(3)->toDateString()])->assertSessionHas('status');
        $c->refresh();
        $this->assertFalse((bool) $c->marketing_opt_in);
        $this->assertTrue($c->flags()->where('flag', 'Deceased')->whereNull('removed_at')->exists());
        $this->get(route('corral.estates'))->assertOk()->assertSee('Jamie Sampleford')->assertSee('200 Example St');
    }

    public function test_bill_check_can_hold_a_run_and_release_it(): void
    {
        $day = substr((string) Bill::max('billed_on'), 0, 10);
        $finance = $this->user('finance@example.com');
        $this->actingAs($finance)->post(route('caboose.bill-check.start'), ['day' => $day])->assertRedirect();
        $check = BillCheck::whereDate('billed_on', $day)->firstOrFail();
        $this->post(route('caboose.bill-check.decide', $check), ['do' => 'held', 'note' => 'Base charge looks doubled'])->assertRedirect();
        $bill = Bill::whereDate('billed_on', $day)->firstOrFail();
        $this->assertNotNull($bill->fresh()->held_at);
        $this->assertStringContainsString('held', BillDelivery::resend($bill->fresh(), $finance));
        foreach ($check->sample as $id) {
            $this->post(route('caboose.bill-check.mark', [$check, $id]), ['ok' => 1])->assertRedirect();
        }
        $this->post(route('caboose.bill-check.decide', $check), ['do' => 'released'])->assertRedirect();
        $this->assertNull($bill->fresh()->held_at);
        $this->get(route('caboose.bill-check', ['day' => $day]))->assertOk()->assertSee('Released');
    }

    public function test_spanish_tickets_go_to_staff_who_speak_spanish_first(): void
    {
        $agents = RangerAgent::with('user')->where('active', true)->whereIn('level', ['agent', 'manager'])->get()->filter(fn ($a) => $a->user?->active)->values();
        $this->assertGreaterThanOrEqual(2, $agents->count());
        [$a, $b] = [$agents[0], $agents[1]];
        RangerAgent::whereNotIn('id', [$a->id, $b->id])->update(['active' => false]);
        foreach ([$a, $b] as $x) {
            $x->update(['topics' => null]);
            $x->user->forceFill(['out_until' => null, 'availability' => 'available'])->saveQuietly();
        }
        SupportTicket::whereIn('assigned_to', [$a->user_id, $b->user_id])->update(['assigned_to' => null]);
        $a->user->forceFill(['languages' => ['English']])->saveQuietly();
        $b->user->forceFill(['languages' => ['English', 'Spanish']])->saveQuietly();
        $c = $this->demo();
        $c->forceFill(['language' => 'Spanish'])->saveQuietly();
        $t = SupportTicket::create(['customer_id' => $c->id, 'name' => $c->name, 'email' => 'sample@example.com', 'subject' => 'Factura', 'topic' => 'billing', 'channel' => 'My Account', 'status' => 'new', 'priority' => 'normal', 'last_activity_at' => now()]);
        $this->assertSame($b->user_id, TicketAutoAssign::pick($t)?->user_id);
    }

    public function test_scoring_check_shows_where_leads_differ_after_you_score(): void
    {
        $lead = $this->user('lead@example.com');
        $call = Phonecall::whereNotNull('transcript')->whereNotNull('user_id')->where('user_id', '!=', $lead->id)->firstOrFail();
        $this->actingAs($lead)->post(route('corral.calibrations.store'), ['phonecall_id' => $call->id])->assertRedirect();
        $cal = CallCalibration::where('phonecall_id', $call->id)->latest('id')->firstOrFail();
        $this->get(route('corral.calibrations.show', $cal))->assertOk()->assertDontSee('Side by Side');
        $scores = array_fill_keys(array_keys(config('corral.call_review')), 2);
        $this->post(route('corral.calibrations.score', $cal), ['scores' => $scores])->assertSessionHas('status');
        $this->get(route('corral.calibrations.show', $cal))->assertOk()->assertSee('Side by Side')->assertSee('Same');
    }

    public function test_paperless_waits_for_the_email_link_then_turns_on(): void
    {
        $c = $this->demo();
        Products::remove($c, 'Paperless Billing');
        $c->forceFill(['paperless' => false, 'email_bounced_at' => null])->saveQuietly();
        $this->actingAs($c, 'customer')->post(route('myaccount.product.toggle', 'paperless-billing'), ['enroll' => 1])->assertSessionHas('status');
        $c->refresh();
        $this->assertNotNull($c->paperless_pending_at);
        $this->assertFalse($c->hasProduct('Paperless Billing'));
        $this->assertDatabaseHas('contact_logs', ['customer_id' => $c->id, 'template' => 'Paperless email check']);
        $link = URL::temporarySignedRoute('paperless.confirm', now()->addDays(7), ['customer' => $c->account, 'e' => substr(hash('sha256', mb_strtolower($c->email)), 0, 16)]);
        $this->get($link)->assertOk()->assertSee('Paperless Billing is on');
        $this->assertTrue($c->fresh()->hasProduct('Paperless Billing'));
    }
}
