<?php

namespace Database\Seeders;

use App\Models\Bill;
use App\Models\BillCheck;
use App\Models\CallCalibration;
use App\Models\CallReview;
use App\Models\Campaign;
use App\Models\CampaignLanding;
use App\Models\Customer;
use App\Models\FeatureSwitch;
use App\Models\OrderRejection;
use App\Models\Phonecall;
use App\Models\ReportRun;
use App\Models\TdspFee;
use App\Models\User;
use App\Support\BillingChoices;
use App\Support\DeliveryChargeNotices;
use App\Support\SurveyEmails;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample data (all fictional) for: rejected orders with reasons, a skipped AutoPay, a delivery charge change,
 * an export waiting for approval, a campaign landing page, sign-up steps, a feature switched off, an estate
 * account, a bill check, staff languages, a scoring check and a paperless email waiting to be confirmed.
 */
class OpsRoundTwoSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@example.com')->first() ?? User::first();
        $csr = User::where('email', 'csr@example.com')->first() ?? $admin;
        $lead = User::where('email', 'lead@example.com')->first() ?? $admin;
        $taylor = User::where('email', 'taylor.demoson@staff.example.com')->first();
        $others = Customer::where('account', '!=', '1219000000')->whereNotIn('status', SurveyEmails::LEAVING)->whereNull('merged_into_id')->orderBy('id')->get();
        if ($others->count() < 20) {
            return;
        }

        // Staff languages: the bilingual rep and a Lead speak Spanish
        User::where('title', 'like', 'Bilingual%')->get()->each(fn ($u) => $u->forceFill(['languages' => ['English', 'Spanish']])->saveQuietly());
        $lead->forceFill(['languages' => ['English', 'Spanish']])->saveQuietly();

        // Rejected orders: two needing a fix, one fixed and resent, one cancelled
        $reasons = array_keys(config('corral.rejections'));
        foreach ([[0, 'open', 'Utility says another provider sent an order the same day.', 1], [1, 'open', null, 0], [2, 'resent', 'Customer confirmed unit number 4B.', 2], [3, 'cancelled', 'Customer decided to stay with their current provider.', 3]] as $i => [$r, $status, $note, $ri]) {
            $c = $others[$i + 2];
            $o = OrderRejection::create(['customer_id' => $c->id, 'reason' => $reasons[[1, 0, 2, 5][$i]], 'note' => $note, 'status' => $status, 'user_id' => $csr->id,
                'resolved_by' => $status === 'open' ? null : $lead->id, 'resolved_at' => $status === 'open' ? null : now()->subDays($i)]);
            $o->forceFill(['created_at' => now()->subDays(6 - $i)])->saveQuietly();
        }

        // Skip AutoPay: one AutoPay customer skipped the next bill
        if ($ap = $others->first(fn ($c) => $c->autopay)) {
            $due = BillingChoices::nextDue($ap);
            $due && $ap->forceFill(['autopay_skip_due' => $due->toDateString()])->saveQuietly();
        }

        // A utility delivery charge going up in 10 days in the area with the most customers; notices sent
        $marketId = Customer::whereIn('status', config('corral.weather_statuses'))->selectRaw('market_id, count(*) n')->groupBy('market_id')->orderByDesc('n')->value('market_id');
        if ($marketId && ($now = TdspFee::where('market_id', $marketId)->whereDate('effective_on', '<=', today())->orderByDesc('effective_on')->first())) {
            TdspFee::create(['market_id' => $marketId, 'per_kwh' => round((float) $now->per_kwh + 0.21, 4), 'per_bill' => round((float) $now->per_bill + 0.35, 2), 'effective_on' => today()->addDays(10), 'created_by' => $admin->id]);
            DeliveryChargeNotices::send();
        }

        // A large export by a rep, waiting for a Lead to approve it; one approved earlier
        foreach ([['waiting', null, null, 8420], ['approved', $lead->id, now()->subDays(3), 6110]] as [$state, $by, $at, $rows]) {
            ReportRun::create(['user_id' => $csr->id, 'app' => 'walker', 'report' => 'payments', 'title' => 'Payments', 'model' => 'Payment', 'params' => [], 'format' => 'xlsx',
                'status' => 'done', 'rows' => $rows, 'file' => null, 'started_at' => now()->subHours(2), 'finished_at' => now()->subHours(2), 'approval' => $state,
                'approved_by' => $by, 'approved_at' => $at, 'approval_note' => $state === 'approved' ? 'For the mailing list check.' : null]);
        }

        // A landing page for a campaign, with visits; sign-up steps over the last 8 weeks
        $camp = Campaign::orderBy('id')->first();
        CampaignLanding::create(['campaign_id' => $camp?->id, 'slug' => 'fall-savings', 'title' => 'Fall Savings', 'headline' => 'Lock in a low rate before winter',
            'body' => "Pick a 12-month fixed plan and your rate won't change all winter.\nSigning up takes about five minutes.", 'button_text' => 'See Plans', 'msid' => '3001',
            'promo_code' => $camp?->promo_code, 'visits' => 312, 'created_by' => $admin->id]);
        $rows = [];
        mt_srand(42);
        foreach (range(0, 55) as $d) {
            $day = today()->subDays($d);
            foreach (range(1, mt_rand(6, 14)) as $v) {
                $visit = hash('sha256', 'sample-visit-'.$d.'-'.$v);
                $msid = mt_rand(0, 3) === 0 ? '3001' : null;
                foreach (['started' => 100, 'address' => 72, 'plan' => 80, 'about' => 70, 'done' => 78] as $step => $keep) {
                    $rows[] = ['visit' => $visit, 'step' => $step, 'msid' => $msid, 'created_at' => $day->copy()->addHours(9 + $v % 10)];
                    if (mt_rand(1, 100) > $keep) {
                        break;
                    }
                }
            }
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('signup_steps')->insert($chunk);
        }

        // A feature turned off for a while
        // A feature that was turned off for a day, then back on (both changes show in Settings History)
        $sw = FeatureSwitch::create(['key' => 'win_back_emails', 'on' => false, 'note' => 'Paused while the new offer wording is reviewed.', 'changed_by' => $admin->id]);
        $sw->update(['on' => true, 'note' => 'Back on: new wording approved.']);

        // An estate account
        $e = $others[10];
        $e->estate()->create(['passed_on' => today()->subDays(18), 'contact_name' => 'Pat Sampleworth', 'relation' => 'Executor', 'phone' => '(555) 010-4417',
            'email' => 'pat.sampleworth@example.com', 'mail_to' => '100 Example Way, Suite 2, Houston, TX 77002', 'note' => 'Death certificate received by email.', 'created_by' => $csr->id]);
        $e->forceFill(['marketing_opt_in' => false])->saveQuietly();
        $e->flags()->create(['flag' => 'Deceased', 'user_id' => $csr->id, 'author' => $csr->name]);

        // A bill check on the latest bill run, half looked over
        if ($day = Bill::max('billed_on')) {
            $check = BillCheck::start(substr((string) $day, 0, 10));
            $marks = [];
            foreach (array_slice($check->sample, 0, 5) as $i => $id) {
                $marks[$id] = ['ok' => $i !== 2, 'note' => $i === 2 ? 'Base charge shows twice.' : null, 'by' => $admin->name, 'at' => now()->subHour()->toDateTimeString()];
            }
            $check->update(['marks' => $marks]);
        }

        // A scoring check: two Leads scored the same call differently
        $call = Phonecall::whereNotNull('transcript')->whereNotNull('user_id')->whereNotIn('user_id', array_filter([$lead->id, $taylor?->id]))->latest('started_at')->first();
        if ($call && $taylor) {
            $cal = CallCalibration::create(['phonecall_id' => $call->id, 'created_by' => $lead->id]);
            $keys = array_keys(config('corral.call_review'));
            foreach ([[$lead, 2], [$taylor, 1]] as $j => [$who, $base]) {
                $scores = collect($keys)->mapWithKeys(fn ($k, $i) => [$k => $j && $i % 3 === 0 ? max(0, $base - 1) : 2])->all();
                $cal->scores()->create(['reviewer_id' => $who->id, 'scores' => $scores, 'percent' => CallReview::percentOf($scores), 'comment' => $j ? 'The caller check felt rushed.' : null]);
            }
        }

        // Paperless asked for in My Account, waiting for the customer to click the email link
        if ($p = $others->first(fn ($c) => $c->email && ! $c->paperless && ! $c->email_bounced_at)) {
            $p->forceFill(['paperless_pending_at' => now()->subDay(), 'paperless_pending_email' => $p->email])->saveQuietly();
        }
    }
}
