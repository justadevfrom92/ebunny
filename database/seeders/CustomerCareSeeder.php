<?php

namespace Database\Seeders;

use App\Models\AccountView;
use App\Models\Callback;
use App\Models\Customer;
use App\Models\Holiday;
use App\Models\LeaveReason;
use App\Models\Payment;
use App\Models\Signup;
use App\Models\StarEntry;
use App\Models\User;
use App\Models\WeatherNotice;
use App\Services\Products;
use App\Support\SurveyEmails;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample data (all fictional) for: holidays, the account View Log, call backs, leaving reasons, unfinished sign-ups,
 * referrals, an AutoPay that failed 3 times, a picked due date, Balanced Billing and a weather notice.
 */
class CustomerCareSeeder extends Seeder
{
    public function run(): void
    {
        $csr = User::where('email', 'csr@example.com')->first();
        $lead = User::where('email', 'lead@example.com')->first();
        $admin = User::where('email', 'admin@example.com')->first();
        $main = Customer::where('account', '1219000000')->first();

        // Holidays (Sheriff → Holidays)
        foreach ([
            ['2026-11-26', 'Thanksgiving Day', true, true], ['2026-11-27', 'Day after Thanksgiving', true, false], ['2026-12-24', 'Christmas Eve', true, false],
            ['2026-12-25', 'Christmas Day', true, true], ['2027-01-01', 'New Year\'s Day', true, true], ['2027-01-18', 'Martin Luther King Jr. Day', false, true],
            ['2027-05-31', 'Memorial Day', true, true], ['2027-07-05', 'Independence Day (observed)', true, true], ['2027-09-06', 'Labor Day', true, true],
        ] as [$date, $name, $texts, $due]) {
            Holiday::create(['date' => $date, 'name' => $name, 'hold_texts' => $texts, 'move_due_dates' => $due]);
        }

        // Who opened the main sample account
        foreach ([[$csr, 1, 'office'], [$lead, 2, 'office'], [$csr, 5, 'vpn'], [$admin, 9, 'office'], [$csr, 16, 'office']] as [$u, $days, $where]) {
            if ($u && $main) {
                AccountView::create(['customer_id' => $main->id, 'user_id' => $u->id, 'ip' => $where === 'vpn' ? '198.51.100.24' : '203.0.113.10', 'created_at' => now()->subDays($days)->setTime(10 + $days % 6, 15)]);
            }
        }

        // Picked due date: the 25th (this December it lands on Christmas, so it moves)
        $main?->update(['bill_due_day' => 25]);

        // Call backs (Corral → Call Backs): a few to make, a few done
        $people = Customer::where('status', 'Good - On Flow')->whereNotNull('phone')->orderBy('id')->limit(8)->get()->values();
        $slot = function (int $daysAhead, string $time): Carbon {
            $d = now('America/Chicago')->startOfDay();
            for ($added = 0; $added < $daysAhead || $d->isWeekend();) {   // business days ahead
                $d->addDay();
                $added += $d->isWeekend() ? 0 : 1;
            }

            return Carbon::parse($d->toDateString().' '.$time, 'America/Chicago')->utc();
        };
        $open = [[0, '08:30', 'Billing question', 'My bill doubled this month', 'myaccount'], [0, '15:00', 'Payment help', null, 'myaccount'], [1, '10:00', 'Moving', 'Moving across town on the 20th', 'corral'],
            [2, '13:30', 'Plan or renewal', null, 'myaccount'], [3, '09:00', 'Service problem', 'Lights flicker at night', 'myaccount']];
        foreach ($open as $i => [$ahead, $time, $reason, $details, $via]) {
            if ($c = $people[$i] ?? null) {
                Callback::create(['customer_id' => $c->id, 'phone' => $c->phone, 'call_at' => $slot($ahead, $time), 'reason' => $reason, 'details' => $details, 'via' => $via,
                    'user_id' => $via === 'corral' ? $csr?->id : null, 'created_at' => now()->subHours(20 - $i * 3)]);
            }
        }
        foreach ([[5, 'done', 'Walked them through the bill'], [6, 'no answer', 'Left a voicemail'], [7, 'cancelled', 'Cancelled by the customer in My Account']] as $j => [$i, $status, $outcome]) {
            if ($c = $people[$i] ?? null) {
                Callback::create(['customer_id' => $c->id, 'phone' => $c->phone, 'call_at' => now()->subDays(2 + $j)->setTime(16, 0), 'reason' => 'Billing question', 'via' => 'myaccount',
                    'status' => $status, 'outcome' => $outcome, 'done_by' => $status === 'cancelled' ? null : $csr?->id, 'done_at' => now()->subDays(2 + $j)->setTime(16, 20)]);
            }
        }

        // Why customers left (Rodeo → Leaving Reasons)
        $left = Customer::whereIn('status', SurveyEmails::LEAVING)->orderBy('id')->get()->values();
        $why = [['price', 'Found a cheaper rate online', 'corral'], ['moving', null, 'myaccount'], ['service', 'Waited too long on hold', 'corral'], ['solar', 'Panels installed', 'myaccount']];
        foreach ($left as $i => $c) {
            [$reason, $comment, $via] = $why[$i % count($why)];
            LeaveReason::record($c, $reason, $comment, $via, $via === 'corral' ? $csr : null)->forceFill(['created_at' => now()->subDays(4 + $i * 9)])->save();
        }

        // Unfinished sign-ups (Rodeo → Unfinished Sign-Ups)
        foreach ([['Jamie', 'Example', 'review', 1, null], ['Riley', 'Sampleton', 'review', 3, 'followed'], ['Casey', 'Testwell', 'plan', 2, null], ['Morgan', 'Fakename', 'review', 5, 'back']] as $i => [$first, $last, $step, $days, $state]) {
            $back = $state === 'back' ? $people[4] ?? null : null;   // came back and finished: the sign-up is that customer's
            if ($back) {
                [$first, $last] = [$back->first_name, $back->last_name];
            }
            $s = Signup::create(['token' => str_pad('demo'.$i, 48, 'x'), 'step' => $back ? 'submitted' : $step, 'email' => $back?->email ?? strtolower($first.'.'.$last).'@example.com',
                'data' => ['first_name' => $first, 'last_name' => $last], 'customer_id' => $back?->id]);
            $s->forceFill(['created_at' => now()->subDays($days), 'updated_at' => now()->subDays($days)->addHour(), 'followed_up_at' => $state ? now()->subDays($days - 1) : null])->saveQuietly();
        }

        // Referrals (Rodeo → Referrals): two customers referred friends; active friends earned their referrer 50 stars
        $referrers = Customer::whereNotNull('referral_code')->where('status', 'Good - On Flow')->orderBy('id')->limit(2)->get()->values();
        $friends = Customer::whereNotIn('id', $referrers->pluck('id'))->whereNull('referred_by')->orderByDesc('id')->limit(5)->get()->values();
        foreach ($friends as $i => $f) {
            $r = $referrers[$i < 3 ? 0 : 1] ?? null;
            if (! $r) {
                continue;
            }
            $f->update(['referred_by' => $r->referral_code]);
            if ($f->status === 'Good - On Flow') {
                StarEntry::create(['customer_id' => $r->id, 'reason' => 'Referral '.$f->account, 'stars' => 50, 'created_at' => now()->subDays(10 + $i)]);
            }
        }
        $referrers->each->syncStars();

        // AutoPay that failed 3 times in a row (Corral banner; the customer was told)
        if ($ap = Customer::where('autopay', true)->where('status', 'Good - On Flow')->where('id', '!=', $main?->id)->orderBy('id')->first()) {
            $last = null;
            foreach ([75, 45, 15] as $d) {
                $last = Payment::create(['customer_id' => $ap->id, 'reference' => 'APF-'.$ap->id.'-'.$d, 'paid_on' => today()->subDays($d), 'amount' => 118.40, 'method' => 'Card', 'source' => 'AutoPay', 'kind' => 'AutoPay', 'status' => 'Failed']);
            }
            $ap->forceFill(['autopay_notice_payment_id' => $last->id])->saveQuietly();
        }

        // Balanced Billing on one account
        if ($bal = Customer::where('status', 'Good - On Flow')->where('id', '!=', $main?->id)->has('bills', '>=', 3)->orderByDesc('id')->first()) {
            Products::add($bal, 'Balanced Billing');
        }

        // A weather notice from last summer
        WeatherNotice::create(['kind' => 'heat', 'zips' => '770, 787', 'channel' => 'Both', 'subject' => 'Extreme heat is on the way', 'message' => config('corral.weather_notices.heat.2'),
            'customers' => 12, 'texts' => 11, 'emails' => 12, 'user_id' => User::where('email', 'marketing@example.com')->value('id'), 'created_at' => now()->subMonths(4), 'updated_at' => now()->subMonths(4)]);
    }
}
