<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerSignIn;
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
    }
}
