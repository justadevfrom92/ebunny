<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\MeterRead;
use Illuminate\Database\Seeder;

/**
 * Sample daily smart-meter readings (fictional) for this month so far and last month, around each customer's usual
 * usage; a few run high. Usage alerts are on for some customers so My Account and the daily check have something to show.
 */
class MeterReadSeeder extends Seeder
{
    public function run(): void
    {
        $from = today()->subMonthNoOverflow()->startOfMonth();
        foreach (Customer::with('bills')->orderBy('id')->get() as $i => $c) {
            $usual = max(400, (float) $c->bills->avg('kwh') ?: 1000);
            $high = $i % 7 === 3;   // these run about 40% over this month
            $rows = [];
            for ($d = $from->copy(); $d->lte(today()); $d->addDay()) {
                $thisMonth = $d->isSameMonth(today());
                $kwh = $usual / 30 * (1 + (($i * 31 + $d->day * 17) % 21 - 10) / 100) * ($thisMonth && $high ? 1.4 : 1);
                $rows[] = ['customer_id' => $c->id, 'read_on' => $d->toDateString(), 'kwh' => round($kwh, 2)];
            }
            MeterRead::insert($rows);
            if ($i % 3 === 0 || $high) {
                $c->forceFill(['usage_alert' => true, 'usage_alert_kwh' => (int) (round($usual * 1.2 / 50) * 50), 'usage_alert_channel' => $i % 2 ? 'email' : 'sms'])->saveQuietly();
            }
        }
    }
}
