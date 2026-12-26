<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\FeeAnswer;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\TicketMacro;
use App\Models\TimeOffRequest;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample data (all fictional) for: fee answers, ticket macros, time off requests, a hardship hold, failed payments
 * to follow up on, and due days on a few plans.
 */
class NextToolsSeeder extends Seeder
{
    public function run(): void
    {
        $lead = User::where('email', 'lead@example.com')->first() ?? User::first();
        $csr = User::where('email', 'csr@example.com')->first() ?? $lead;

        // Corral → Fee Answers
        foreach ([
            ['Returned payment fee', 'Your payment on {date} was returned by your bank, so a {amount} returned payment fee was added. Paying with a different card or account avoids it next time.'],
            ['Disconnect/reconnect fee', 'The utility charges us to turn service back on after a disconnect, and that {amount} fee is passed through on your bill from {date}.'],
            ['Meter re-read fee', 'A meter re-read was asked for on your account, and the utility charged {amount} for the trip on {date}. If the first read was wrong, call us and we\'ll ask for it back.'],
        ] as [$fee, $answer]) {
            FeeAnswer::firstOrCreate(['fee' => $fee], ['answer' => $answer, 'user_id' => $lead?->id]);
        }

        // Ranger → Macros
        foreach ([
            ['Payment posted', "Hi {first_name},\n\nYour payment has posted to account {account} and your balance is up to date. Thanks for reaching out!\n\n{agent}", 'solved', 'billing', true, 14],
            ['Need more info', "Hi {first_name},\n\nThanks for your message. Could you send us the service address and the best phone number to reach you? Then we can look into this for you.\n\n{agent}", 'waiting', null, true, 9],
            ['Outage: call the utility', "Hi {first_name},\n\nSorry your power is out. Outages are fixed by your local utility, so please call the number on the Outages page to report it. They can tell you when it should be back.\n\n{agent}", 'solved', 'outage', true, 6],
            ['Move date set', "Hi {first_name},\n\nYour move is all set. We'll let you know as soon as the utility confirms the date.\n\n{agent}", 'waiting', 'service', false, 2],
        ] as [$name, $body, $status, $topic, $shared, $uses]) {
            TicketMacro::firstOrCreate(['name' => $name], ['body' => $body, 'status' => $status, 'topic' => $topic, 'shared' => $shared, 'uses' => $uses, 'user_id' => $shared ? $lead?->id : $csr?->id]);
        }

        // Account → Schedule: time off (one waiting, one approved, one not approved)
        $staff = User::whereIn('email', ['morgan.placeholder@staff.example.com', 'jordan.sampleton@staff.example.com', 'riley.testwood@staff.example.com'])->orderBy('id')->get();
        if ($staff->count() === 3 && ! TimeOffRequest::exists()) {
            $mon = today('America/Chicago')->startOfWeek();
            TimeOffRequest::create(['user_id' => $staff[0]->id, 'starts_on' => $mon->copy()->addDays(9), 'ends_on' => $mon->copy()->addDays(11), 'reason' => 'vacation', 'note' => 'Family trip']);
            TimeOffRequest::create(['user_id' => $staff[1]->id, 'starts_on' => $mon->copy()->addDays(3), 'ends_on' => $mon->copy()->addDays(3), 'reason' => 'appointment', 'status' => 'approved', 'decided_by' => $lead?->id, 'decided_at' => now()->subDays(2)]);
            TimeOffRequest::create(['user_id' => $staff[2]->id, 'starts_on' => $mon->copy()->addDays(4), 'ends_on' => $mon->copy()->addDays(5), 'reason' => 'other', 'status' => 'denied', 'decided_by' => $lead?->id, 'decided_at' => now()->subDay(), 'decision_note' => 'Two people already off that day; can you pick the next week?']);
        }

        // A hardship hold on a past-due live customer
        $live = Customer::whereIn('status', config('corral.weather_statuses'))->where('account', '!=', '1219000000')->orderBy('id')->get();
        $held = $live->first(fn ($c) => (float) $c->balance > 0 && ! $c->hardship_reason);
        $held?->forceFill(['hardship_reason' => 'military', 'hardship_until' => today()->addDays(60), 'hardship_note' => 'Deployed overseas; spouse is on the account.', 'hardship_by' => $lead?->id])->save();

        // Failed payments to follow up on: the latest payment failed on a few accounts
        foreach ($live->reject(fn ($c) => $c->is($held))->slice(3, 4)->values() as $i => $c) {
            Payment::create(['customer_id' => $c->id, 'reference' => 'FPD-'.$c->id.'-'.$i, 'method' => 'Card', 'amount' => [84.12, 132.5, 61.07, 210.4][$i], 'status' => 'Failed', 'source' => ['AutoPay', 'MyAccount', 'Phone', 'AutoPay'][$i],
                'paid_on' => today()->subDays([1, 3, 6, 12][$i]), 'created_at' => now()->subDays([1, 3, 6, 12][$i]),
                'followed_up_at' => $i === 3 ? now()->subDays(10) : null, 'followed_up_by' => $i === 3 ? $csr?->id : null]);
        }

        // Due days on the 12-month residential plans
        Plan::where('type', 'Resi')->where('term', 12)->update(['due_days' => 16]);
    }
}
