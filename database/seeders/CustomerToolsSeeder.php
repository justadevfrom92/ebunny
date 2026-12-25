<?php

namespace Database\Seeders;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\CustomerSignIn;
use App\Models\Payment;
use App\Support\BillCharges;
use Illuminate\Database\Seeder;

/** Sample data (all fictional): earlier My Account sign-ins for the sample customer, and high-usage day alerts turned on. */
class CustomerToolsSeeder extends Seeder
{
    public function run(): void
    {
        if (! $c = Customer::where('account', '1219000000')->first()) {
            return;
        }
        foreach ([
            [now()->subDays(1)->setTime(19, 12), 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) AppleWebKit/605.1.15 Version/17.2 Mobile/15E148 Safari/604.1', '198.51.100.23', null],
            [now()->subDays(6)->setTime(8, 40), 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36', '203.0.113.61', now()->subDays(6)->setTime(9, 5)],
            [now()->subDays(13)->setTime(21, 2), 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_2) AppleWebKit/605.1.15 Version/17.2 Safari/605.1.15', '203.0.113.61', now()->subDays(13)->setTime(21, 30)],
        ] as $i => [$at, $ua, $ip, $out]) {
            CustomerSignIn::create(['customer_id' => $c->id, 'session_id' => 'sample-'.$i, 'ip' => $ip, 'user_agent' => $ua, 'created_at' => $at,
                'last_seen_at' => $out ?? $at->copy()->addMinutes(14), 'signed_out_at' => $out, 'signed_out_by' => $out ? 'themselves' : null]);
        }
        $c->update(['spike_alert' => true]);

        // The sample customer's bills stopped in July: add the monthly bills since (paid by AutoPay), so the
        // dashboard's Next Bill Estimate has a current period to work from
        $last = Bill::where('customer_id', $c->id)->orderByDesc('billed_on')->first();
        $billed = $last?->billed_on?->copy();
        foreach ([1220, 1110, 1290, 1470] as $i => $kwh) {
            if (! $billed || ($next = $billed->copy()->addMonth())->gt(today())) {
                break;
            }
            $b = Bill::create(['customer_id' => $c->id, 'reference' => 'BILL-'.str_pad((string) (90010 + $i), 5, '0', STR_PAD_LEFT), 'invoice' => strtoupper($next->format('M')).(8132950 + $i),
                'billed_on' => $next, 'period_start' => $billed, 'period_end' => $next->copy()->subDay(), 'due_on' => $next->copy()->addDays(16), 'kwh' => $kwh, 'amount' => 0, 'bill_type' => 'original']);
            BillCharges::store($b, true);
            $b->refresh()->update(['paid_on' => $next->copy()->addDays(5), 'amount_paid' => $b->amount, 'ontime' => true]);
            Payment::create(['customer_id' => $c->id, 'reference' => 'PAY-'.(90010 + $i), 'paid_on' => $next->copy()->addDays(5), 'paid_time' => '06:00:00', 'amount' => $b->amount,
                'method' => 'ACH', 'source' => 'AutoPay', 'kind' => 'Balance Payment', 'status' => 'Success', 'receipt_sent_at' => $next->copy()->addDays(5)]);
            $billed = $next;
        }
    }
}
