<?php

namespace Database\Seeders;

use App\Models\Bill;
use App\Models\BillMessage;
use App\Models\Callback;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\GuideArticle;
use App\Models\PeakDay;
use App\Models\Phonecall;
use App\Models\Plan;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\SaveAttempt;
use App\Models\SaveOffer;
use App\Models\ShiftSwap;
use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample data (all fictional) for: budgets, contact choices, peak days, bill delivery and bounced bills, bill messages,
 * staff shifts and swaps, save offers, Staff Guide quizzes, call backs taken and overdue, calls in progress and "away" staff.
 */
class FloorOpsSeeder extends Seeder
{
    public function run(): void
    {
        $lead = User::where('email', 'lead@example.com')->first() ?? User::first();
        $csr = User::where('email', 'csr@example.com')->first() ?? $lead;
        $staff = User::whereIn('email', ['csr@example.com', 'lead@example.com', 'morgan.placeholder@staff.example.com', 'jordan.sampleton@staff.example.com',
            'riley.testwood@staff.example.com', 'quinn.mockridge@staff.example.com', 'taylor.demoson@staff.example.com'])->orderBy('id')->get();
        $live = Customer::whereIn('status', config('corral.weather_statuses'))->orderBy('id')->get();
        $demo = Customer::where('account', '1219000000')->first() ?? $live->first();

        // My Account: a budget and contact choices on the demo account; a few customers want peak day alerts
        $demo?->forceFill(['budget_amount' => 150, 'peak_alerts' => true])->save();
        $live->first(fn ($c) => ! $c->is($demo))?->forceFill(['contact_prefs' => ['bills' => 'both', 'payments' => 'email']])->save();
        $live->skip(1)->take(4)->each(fn ($c) => $c->forceFill(['peak_alerts' => true])->save());
        $zips = $live->pluck('zip')->filter()->unique()->values();
        PeakDay::create(['day' => today()->addDays(3), 'start_hour' => 15, 'end_hour' => 19, 'zips' => null, 'note' => 'Credits are doubled this time.', 'user_id' => $lead->id]);
        PeakDay::create(['day' => today()->addDays(9), 'start_hour' => 14, 'end_hour' => 18, 'zips' => $zips->take(3)->implode(', '), 'user_id' => $lead->id]);
        PeakDay::create(['day' => today()->subDays(12), 'start_hour' => 16, 'end_hour' => 20, 'zips' => null, 'sent_at' => today()->subDays(13)->setTime(21, 0), 'sent_count' => 6, 'user_id' => $lead->id]);

        // Bill delivery: tie each "Bill Ready" email to its bill and the address it went to
        foreach (Bill::with('customer')->get() as $b) {
            ContactLog::where('customer_id', $b->customer_id)->where('channel', 'Email')->where('template', 'Bill Ready')->whereNull('bill_id')
                ->whereBetween('created_at', [$b->billed_on->copy()->startOfDay(), $b->billed_on->copy()->addDay()->endOfDay()])
                ->update(['bill_id' => $b->id, 'to_address' => $b->customer?->email]);
        }
        // A few recent ones bounced, one blocked (the address is on the suppression list)
        $recent = ContactLog::whereNotNull('bill_id')->where('template', 'Bill Ready')->where('created_at', '>=', now()->subDays(45))->orderByDesc('id')->get()->unique('customer_id')->take(4)->values();
        foreach ($recent as $i => $e) {
            $i === 3 ? $e->update(['status' => 'suppressed', 'sent_at' => null, 'opened_at' => null])
                : $e->update(['dropped_at' => $e->created_at->copy()->addMinutes(2), 'opened_at' => null, 'clicked_at' => null, 'to_address' => $i === 0 ? 'old.address@example.net' : $e->to_address]);
        }

        // Bill messages: one printing now for everyone, one coming up for a few ZIPs and plans
        BillMessage::create(['title' => 'Winter tips', 'body' => 'Set your thermostat to 68°F when you\'re home and lower when you\'re away to save on heating.',
            'starts_on' => today()->subDays(45), 'ends_on' => today()->addDays(40), 'user_id' => $lead->id]);
        BillMessage::create(['title' => 'Rate review reminder', 'body' => 'Your plan ends soon? Compare plans in My Account → Plan & Renewal before your renewal date.',
            'starts_on' => today()->addDays(10), 'ends_on' => today()->addDays(60), 'zips' => $zips->take(2)->values()->all(),
            'plan_ids' => Plan::orderBy('id')->limit(2)->pluck('id')->all(), 'user_id' => $lead->id]);

        // Rising bills: three customers whose last 3 bills each went up
        foreach ($live->skip(2)->take(3)->values() as $i => $c) {
            $last = $c->bills()->orderByDesc('billed_on')->limit(3)->get()->reverse()->values();
            if ($last->count() === 3) {
                $base = max(60, (float) $last[0]->amount);
                foreach ([1.0, 1.22 + $i * 0.05, 1.48 + $i * 0.12] as $k => $f) {
                    $last[$k]->forceFill(['amount' => round($base * $f, 2), 'kwh' => (int) round(max(400, (int) $last[0]->kwh) * ($i === 1 ? 1 + ($f - 1) / 4 : $f))])->saveQuietly();
                }
            }
        }

        // Shifts this week and next, Monday to Friday
        $start = today('America/Chicago')->startOfWeek();
        $times = [['08:00', '16:30'], ['09:00', '17:30'], ['10:00', '18:30'], ['07:30', '16:00']];
        foreach ($staff as $n => $u) {
            foreach (range(0, 11) as $d) {
                $day = $start->copy()->addDays($d);
                if ($day->isWeekend() || ($n + $d) % 6 === 5) {
                    continue;
                }
                [$from, $to] = $times[$n % 4];
                StaffShift::create(['user_id' => $u->id, 'day' => $day->toDateString(), 'start_time' => $from, 'end_time' => $to, 'note' => $u->is($lead) && $d === 1 ? 'Training new hires' : null, 'created_by' => $lead->id]);
            }
        }
        $later = fn (User $u) => StaffShift::where('user_id', $u->id)->whereDate('day', '>', today()->toDateString())->orderBy('day')->get();
        $others = $staff->reject(fn ($u) => $u->is($csr) || $u->is($lead))->values();
        if ($others->count() >= 3 && ($mine = $later($csr)->first())) {
            ShiftSwap::create(['staff_shift_id' => $mine->id, 'from_user_id' => $csr->id, 'to_user_id' => $others[0]->id, 'note' => 'Dentist in the morning']);
            if ($s = $later($others[1])->skip(1)->first()) {
                ShiftSwap::create(['staff_shift_id' => $s->id, 'from_user_id' => $others[1]->id, 'to_user_id' => $others[2]->id, 'status' => 'accepted', 'accepted_at' => now()->subHours(3), 'note' => 'Family visit']);
            }
            if ($s = StaffShift::where('user_id', $others[2]->id)->whereDate('day', '<', today()->toDateString())->first()) {
                $sw = ShiftSwap::create(['staff_shift_id' => $s->id, 'from_user_id' => $others[0]->id, 'to_user_id' => $others[2]->id, 'status' => 'approved', 'accepted_at' => now()->subDays(4), 'decided_by' => $lead->id, 'decided_at' => now()->subDays(4)]);
                $sw->forceFill(['updated_at' => now()->subDays(4)])->saveQuietly();
            }
        }

        // Save offers and what happened when staff used them
        $offers = collect([
            ['Lower renewal rate', ['price'], 'Let me check what I can do on price. If you renew today, I can move you to our current 12-month rate, which is lower than what you have now.', null],
            ['Loyalty bill credit', ['price', 'service', 'billing'], 'You\'ve been with us a while and I\'d like to keep you. I can put a $25 credit on your next bill if you stay.', 25],
            ['Take your plan with you', ['moving'], 'If you\'re moving in Texas, we can start service at your new address and keep the same plan and rate, with no new deposit.', null],
            ['Balanced Billing', ['billing'], 'If your bills jump around, Balanced Billing evens them out to about the same amount each month.', null],
            ['Call back from a Lead', ['service'], 'I\'m sorry it hasn\'t gone well. I can have a Lead call you back today to fix this before you decide.', null],
        ])->map(fn ($o) => SaveOffer::create(['name' => $o[0], 'reasons' => $o[1], 'script' => $o[2], 'credit' => $o[3]]));
        $people = $staff->values();
        foreach ($live->take(14)->values() as $i => $c) {
            $o = $offers[$i % $offers->count()];
            SaveAttempt::create(['customer_id' => $c->id, 'user_id' => $people[$i % $people->count()]->id, 'save_offer_id' => $o->id, 'reason' => $o->reasons[0],
                'action' => $i % 3 ? 'cancel-order' : 'move-out', 'outcome' => $i % 5 < 2 ? 'saved' : 'declined', 'created_at' => now()->subDays(2 + $i * 3)->setTime(10 + $i % 7, 15)]);
        }

        // Staff Guide quizzes: three questions on the first three how-tos, and some tries
        $quiz = [
            1 => [['When logging a call, what is required?', ['The Call Reason', 'A note to the Lead', 'The customer\'s email'], 0],
                ['Which Direction do you pick when the customer called us?', ['To the customer', 'From the customer', 'Either one'], 1],
                ['When should you use Other as the call reason?', ['Always', 'Only if nothing else fits', 'For billing calls'], 1]],
            2 => [['Where do you start a payment arrangement?', ['Caboose → Refunds', 'The account\'s Actions panel', 'My Account'], 1],
                ['Which list holds Billing - Payment Arrangement?', ['-- Status --', '-- Customer Service --', '-- Marketing --'], 1],
                ['Where does the arrangement show after you submit?', ['Corral → Payment Plans', 'Rodeo → Campaigns', 'Nowhere'], 0]],
            3 => [['How does a credit balance show in the Balances panel?', ['As a negative amount', 'In red text', 'It doesn\'t show'], 0],
                ['Can the refund be more than the credit balance or deposit held?', ['Yes', 'No', 'Only by check'], 1],
                ['Which ways can a refund be sent?', ['Cash only', 'Check, Card or ACH', 'Gift card'], 1]],
        ];
        foreach ($quiz as $articleId => $qs) {
            if (! GuideArticle::find($articleId)) {
                continue;
            }
            $made = collect($qs)->map(fn ($q) => QuizQuestion::create(['guide_article_id' => $articleId, 'question' => $q[0], 'choices' => $q[1], 'answer' => $q[2]]));
            foreach ($people->take(5)->values() as $n => $u) {
                if (($n + $articleId) % 4 === 0) {
                    continue;
                }
                $answers = $made->mapWithKeys(fn ($q, $k) => [$q->id => ($k + $n) % 3 === 2 ? ($q->answer + 1) % count($q->choices) : $q->answer]);
                QuizAttempt::create(['user_id' => $u->id, 'guide_article_id' => $articleId, 'answers' => $answers->all(), 'total' => $made->count(),
                    'score' => $made->filter(fn ($q) => $answers[$q->id] === $q->answer)->count(), 'created_at' => now()->subDays(10 - $n - $articleId)->setTime(11, 30)]);
            }
        }

        // Call backs: two taken by the CSR (one late, so its alert already went out), one taken by a coworker
        $open = Callback::where('status', 'open')->orderBy('call_at')->get();
        if ($first = $open->first()) {
            $first->forceFill(['call_at' => now()->subMinutes(35), 'claimed_by' => $csr->id, 'claimed_at' => now()->subHour(), 'overdue_alerted_at' => now()->subMinutes(15)])->save();
        }
        $open->skip(1)->take(1)->each(fn ($cb) => $cb->forceFill(['claimed_by' => $csr->id, 'claimed_at' => now()->subMinutes(20)])->save());
        if ($others->isNotEmpty()) {
            $open->skip(2)->take(1)->each(fn ($cb) => $cb->forceFill(['claimed_by' => $others[0]->id, 'claimed_at' => now()->subMinutes(50)])->save());
        }

        // Live Board: two people on a call right now, one away
        foreach ($people->take(2) as $n => $u) {
            $c = $live[$n + 3] ?? $live->first();
            Phonecall::create(['customer_id' => $c?->id, 'user_id' => $u->id, 'agent_id' => 'A'.(120 + $n), 'phone' => $c?->phone, 'direction' => $n ? 'outbound' : 'inbound',
                'started_at' => now()->subMinutes(4 + $n * 7), 'duration_sec' => 0]);
        }
        $others->get(1)?->forceFill(['availability' => 'away'])->save();
    }
}
