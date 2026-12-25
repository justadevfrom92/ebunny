<?php

namespace Database\Seeders;

use App\Models\BillDispute;
use App\Models\CallReview;
use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\CustomerProduct;
use App\Models\DisconnectHold;
use App\Models\EsiidHold;
use App\Models\GuideArticle;
use App\Models\LedgerEntry;
use App\Models\MeterPhoto;
use App\Models\PaymentExtension;
use App\Models\Phonecall;
use App\Models\RangerAgent;
use App\Models\TrainingItem;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\BillingChoices;
use App\Support\EsiidConflicts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Sample data (all fictional) for: Balanced Billing true-up, prepaid, bill disputes, payment extensions, disconnect
 * holds, paperless sign-ups, auto-assign topics, training, call reviews, ESIID conflicts, meter photos and source spend.
 */
class NewToolsSeeder extends Seeder
{
    public function run(): void
    {
        $lead = User::where('name', 'Taylor Demoson')->first() ?? User::first();
        $csLead = User::where('email', 'cslead@example.com')->first() ?? $lead;
        $morgan = User::where('name', 'Morgan Placeholder')->first();
        $jordan = User::where('name', 'Jordan Sampleton')->first();
        $riley = User::where('name', 'Riley Testwood')->first();
        $finance = User::where('email', 'finance@example.com')->first() ?? $lead;
        $pool = Customer::where('status', 'Good - On Flow')->where('type', 'Residential')->whereNotIn('account', ['1219000000', '1219012357', '1219005492'])->whereHas('bills')->orderBy('id')->get();

        // Balanced Billing on a sample sign-in account (Dakota Sample) for its last four bills, so the true-up preview shows
        if (($bb = Customer::where('account', '1219012357')->first()) && ! $bb->balanced_amount) {
            $since = $bb->bills()->latest('billed_on')->skip(3)->value('billed_on') ?? today()->subMonths(4);   // four bills on it so far
            CustomerProduct::firstOrCreate(['customer_id' => $bb->id, 'product' => 'Balanced Billing', 'removed_at' => null], ['created_at' => $since]);
            $bb->forceFill(['balanced_amount' => BillingChoices::balanced($bb)[0] ?? 150.0, 'balanced_since' => $since])->saveQuietly();
        }

        // Prepaid: a sample sign-in account with $64.50 paid ahead
        if ($pp = Customer::where('account', '1219005492')->first()) {
            $pp->forceFill(['prepaid' => true, 'balance' => -64.50, 'prepaid_alert_days' => 5])->saveQuietly();
        }

        // Bill disputes: one late, one in progress, one credited, one denied
        foreach ([[1, 32.40, 'Says the October bill used an estimated read; they were away for two weeks.', -25, 'open'], [2, 18.75, 'Charged a meter re-read fee they did not ask for.', 14, 'open'],
            [3, 45.00, 'Bill shows 400 kWh more than the month before with no change at home.', -40, 'credited'], [4, 12.00, 'Thinks the late fee was charged after paying on time.', -50, 'denied']] as [$i, $amt, $why, $days, $status]) {
            if (! $c = $pool[$i] ?? null) {
                continue;
            }
            $bill = $c->bills()->latest('billed_on')->first();
            $d = BillDispute::create(['customer_id' => $c->id, 'bill_id' => $bill?->id, 'amount' => $amt, 'reason' => $why, 'status' => $status, 'opened_by' => $morgan?->id,
                'due_by' => today()->addDays($days + config('billing.dispute_days')), 'created_at' => now()->addDays($days)->subHours(3)]);
            if ($status !== 'open') {
                $d->update(['resolved_at' => now()->addDays($days + 6), 'resolved_by' => $lead->id, 'credit_amount' => $status === 'credited' ? $amt : null,
                    'resolution' => $status === 'credited' ? 'The utility confirmed the read was estimated high; credited the difference.' : 'Payment posted two days after the due date; the fee stands.']);
                if ($status === 'credited') {
                    LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'credit', 'amount' => $amt, 'description' => 'Bill dispute #'.$d->id.' credit', 'status' => 'applied', 'user_id' => $lead->id, 'decided_by' => $finance->id, 'decided_at' => now()->addDays($days + 7)]);
                }
            }
        }

        // A payment extension from My Account
        if ($c = $pool[5] ?? null) {
            $b = $c->bills()->latest('billed_on')->first();
            PaymentExtension::create(['customer_id' => $c->id, 'bill_id' => $b?->id, 'from_date' => today()->subDays(20), 'to_date' => today()->subDays(13), 'source' => 'My Account', 'created_at' => now()->subDays(22)]);
        }

        // Disconnect holds: last summer's heat, and a cold snap coming up in the Houston area
        DisconnectHold::create(['starts_on' => today()->setDate(2026, 8, 11), 'ends_on' => today()->setDate(2026, 8, 14), 'reason' => 'Extreme heat warning', 'created_by' => $lead->id]);
        DisconnectHold::create(['starts_on' => today()->addDays(3), 'ends_on' => today()->addDays(5), 'reason' => 'Hard freeze forecast', 'zips' => '770, 773, 774', 'created_by' => $lead->id]);

        // Paperless sign-ups and turn-offs over the year
        $paper = Customer::orderBy('id')->limit(30)->get();
        foreach ($paper as $i => $c) {
            $at = now()->subDays(12 + $i * 11)->setTime(9 + $i % 8, 15);
            $on = $i % 5 !== 4;
            $credit = $on && $i % 3 !== 2 ? (float) config('billing.paperless_credit') : null;
            DB::table('paperless_changes')->insert(['customer_id' => $c->id, 'on' => $on, 'credit' => $credit ?: null, 'created_at' => $at]);
            if ($credit) {
                LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'credit', 'amount' => $credit, 'description' => 'Paperless sign-up credit', 'status' => 'applied', 'created_at' => $at]);
                $c->forceFill(['paperless_credited_at' => $at])->saveQuietly();
            }
        }

        // Auto-assign topics
        foreach (['Morgan Placeholder' => ['billing', 'plan'], 'Jordan Sampleton' => ['billing'], 'Riley Testwood' => ['service', 'outage'], 'Quinn Mockridge' => ['account', 'rewards', 'other']] as $name => $topics) {
            RangerAgent::whereIn('user_id', User::where('name', $name)->select('id'))->update(['topics' => json_encode($topics)]);
        }

        // Training checklist, written by the CS Leads; linked to the Staff Guide how-tos
        $g = fn ($t) => GuideArticle::where('title', $t)->value('id');
        $steps = [
            ['Set up two-step sign-in on your admin account', 'Do it on day one: Account → Two-Step Sign-in.', $g('Turn on two-step sign-in')],
            ['Read the account page with a Lead', 'Sit with a Lead for 30 minutes on a live account: Balances, Flags, Notes, Actions.', null],
            ['Shadow 5 phone calls', 'Listen in with a Lead. Note how they verify the caller before giving account details.', null],
            ['Log a phone call on a sample account', 'Use a sample account, pick a call reason and write a clear note.', $g('Log a phone call with a customer')],
            ['Set up a payment arrangement', 'With a Lead watching, on a sample account.', $g('Set up a payment arrangement')],
            ['Answer 3 support tickets', 'A Lead reads your replies before they go out.', $g('Answer a support ticket')],
            ['Request a refund', 'On a sample account with a credit balance.', $g('Request a refund of a credit balance or deposit')],
            ['Take 10 calls on your own', 'A Lead reviews two of them (Corral → Call Reviews).', null],
        ];
        $items = collect($steps)->map(fn ($s, $i) => TrainingItem::create(['title' => $s[0], 'details' => $s[1], 'guide_article_id' => $s[2], 'sort' => ($i + 1) * 10]));
        foreach ([[$morgan, 6, 5], [$jordan, 4, 2], [$riley, 2, 0]] as [$u, $ticked, $signed]) {
            if (! $u) {
                continue;
            }
            foreach ($items->take($ticked) as $i => $it) {
                DB::table('training_progress')->insert(['user_id' => $u->id, 'training_item_id' => $it->id, 'done_at' => now()->subDays(30 - $i * 3),
                    'signed_off_at' => $i < $signed ? now()->subDays(29 - $i * 3) : null, 'signed_off_by' => $i < $signed ? $csLead->id : null]);
            }
        }

        // Call reviews by the Leads
        $calls = Phonecall::whereNotNull('transcript')->whereNotNull('user_id')->whereNotIn('user_id', [$lead->id, $csLead->id])->latest('started_at')->limit(30)->get();
        $patterns = [[2, 2, 2, 2, 2, 2, 2], [2, 1, 2, 2, 1, 2, 2], [2, 2, 2, 1, 0, 2, 1], [1, 0, 2, 2, 2, 2, 2], [2, 2, 1, 2, 1, 1, 2], [2, 2, 2, 2, 2, 1, 2]];
        foreach ($calls->filter(fn ($c, $i) => $i % 2 === 1)->values() as $i => $call) {
            $scores = array_combine(array_keys(config('corral.call_review')), $patterns[$i % count($patterns)]);
            CallReview::create(['phonecall_id' => $call->id, 'user_id' => $call->user_id, 'reviewer_id' => $i % 2 ? $lead->id : $csLead->id, 'scores' => $scores, 'percent' => CallReview::percentOf($scores),
                'comment' => [null, 'Good call. Verify the service address before reading the balance.', 'Log the call reason and what you told them; the note was empty.', 'Ask for the account holder\'s name first.', 'Nice and patient. Offer AutoPay at the end.', null][$i % 6],
                'created_at' => $call->started_at->copy()->addDay()]);
        }

        // ESIID conflicts: a switch hold on one pending enrollment, and one pending enrollment on an ESIID already on flow
        $pending = Customer::whereIn('status', EsiidConflicts::PENDING)->whereNotNull('esiid')->orderBy('id')->get();
        if ($p = $pending[0] ?? null) {
            EsiidHold::create(['esiid' => $p->esiid, 'reason' => 'Switch hold from the utility: unpaid balance with the previous provider', 'placed_on' => today()->subDays(4), 'created_by' => $lead->id]);
        }
        if (($p = $pending[1] ?? null) && ($onFlow = $pool[6] ?? null)) {
            $p->forceFill(['esiid' => $onFlow->esiid])->saveQuietly();
        }
        foreach (EsiidConflicts::all()->groupBy(fn ($r) => $r['customer']->id) as $list) {
            WorkItem::firstOrCreate(['queue' => 'esiid-conflicts', 'customer_id' => $list->first()['customer']->id, 'resolved_at' => null], ['summary' => 'ESIID '.$list->first()['customer']->esiid.': '.$list->pluck('detail')->implode(' · ')]);
        }

        // Meter photos: drawn sample meter displays (no real photos)
        foreach ([[$pool[7] ?? null, 48213, 2, 'new', 'The bill says 1,480 kWh but we were on vacation.'], [$pool[8] ?? null, 30577, 9, 'matches', null], [$pool[9] ?? null, 61902, 15, 're-read', 'Read looks way off.']] as [$c, $reading, $ago, $status, $note]) {
            if (! $c) {
                continue;
            }
            $path = 'customer-files/'.$c->account.'/meter-photo-sample-'.$reading.'.png';
            Storage::disk('local')->put($path, self::meterImage($reading));
            $f = CustomerFile::create(['customer_id' => $c->id, 'name' => 'Meter photo '.today()->subDays($ago)->format('Y-m-d').'.png', 'kind' => 'upload', 'path' => $path,
                'size' => Storage::disk('local')->size($path), 'uploaded_by' => 'Customer', 'upload_type' => 'Meter photo', 'created_at' => now()->subDays($ago)]);
            $mp = MeterPhoto::create(['customer_id' => $c->id, 'customer_file_id' => $f->id, 'reading' => $reading, 'taken_on' => today()->subDays($ago), 'note' => $note, 'status' => $status,
                'reviewed_by' => $status !== 'new' ? $morgan?->id : null, 'reviewed_at' => $status !== 'new' ? now()->subDays($ago - 1) : null,
                'review_note' => ['new' => null, 'matches' => 'Their reading lines up with the utility\'s reads for that week.', 're-read' => 'Photo shows about 600 kWh less than the utility read; asked for a re-read.'][$status], 'created_at' => now()->subDays($ago)]);
            if ($status === 'new') {
                WorkItem::create(['queue' => 'meter-photos', 'customer_id' => $c->id, 'summary' => 'Meter photo: '.number_format($reading).' kWh on '.$mp->taken_on->format('n/j/Y')]);
            }
        }

        // Marketing spend by MSID for the last 12 months
        foreach (['3001' => 1800, '32001' => 650, '41001' => 900, '52001' => 400] as $msid => $base) {
            foreach (range(11, 1) as $m) {
                DB::table('channel_spend')->insert(['msid' => $msid, 'month' => now()->startOfMonth()->subMonths($m)->format('Y-m'), 'amount' => $base + ($m * 37 % 200), 'user_id' => $finance->id, 'created_at' => now()->subMonths($m - 1)->startOfMonth(), 'updated_at' => now()->subMonths($m - 1)->startOfMonth()]);
            }
        }
    }

    /** A drawn digital meter display showing $reading (sample image, not a photo) */
    private static function meterImage(int $reading): string
    {
        $im = imagecreatetruecolor(480, 320);
        imagefilledrectangle($im, 0, 0, 480, 320, imagecolorallocate($im, 96, 104, 112));
        imagefilledellipse($im, 240, 160, 300, 300, imagecolorallocate($im, 226, 230, 233));
        imagefilledrectangle($im, 140, 130, 340, 190, imagecolorallocate($im, 160, 176, 120));
        $ink = imagecolorallocate($im, 30, 34, 28);
        $digits = str_pad((string) $reading, 6, '0', STR_PAD_LEFT);
        foreach (str_split($digits) as $i => $d) {
            imagestring($im, 5, 160 + $i * 28, 150, $d, $ink);
        }
        imagestring($im, 3, 222, 200, 'kWh', $ink);
        imagestring($im, 2, 188, 90, 'SAMPLE METER', imagecolorallocate($im, 90, 96, 100));
        ob_start();
        imagepng($im);
        imagedestroy($im);

        return (string) ob_get_clean();
    }
}
