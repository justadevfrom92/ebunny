<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\ReferenceRow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deposit interest: simple interest on the deposit held, at the year's rate from Caboose → Interest Rates, for the days
 * of that year the deposit was held (from service start, or sign-up when there's no start date, to closing or today).
 */
class DepositInterest
{
    /** The year's rate in percent, or null when Interest Rates has no row for it */
    public static function rate(int $year): ?float
    {
        $row = ReferenceRow::where('table_key', 'interest-rates')->get()->first(fn ($r) => (int) ($r->cells[0] ?? 0) === $year);

        return $row ? (float) str_replace(['%', ' '], '', (string) ($row->cells[1] ?? '')) : null;
    }

    /** One row per account holding a deposit: [customer, deposit, days, amount, credited (stored row or null)] */
    public static function forYear(int $year): Collection
    {
        $rate = self::rate($year);
        if ($rate === null) {
            return collect();
        }
        $from = Carbon::create($year, 1, 1)->startOfDay();
        $to = min(Carbon::create($year, 12, 31)->endOfDay(), now());
        $stored = DB::table('deposit_interest')->where('year', $year)->get()->keyBy('customer_id');
        $perYear = (int) config('billing.deposit_interest.days_in_year');

        return Customer::where('deposit_held', '>', 0)->orderBy('account')->get()->map(function (Customer $c) use ($from, $to, $rate, $stored, $perYear) {
            $start = Carbon::parse($c->actual_start ?? $c->start_date ?? $c->created_at)->startOfDay();
            $end = $c->closed_on ? min(Carbon::parse($c->closed_on)->endOfDay(), $to) : $to;
            $days = max(0, (int) floor(max($start, $from)->diffInDays($end, false)) + 1);
            if ($start->gt($end) || $days === 0) {
                return null;
            }
            $amount = round((float) $c->deposit_held * $rate / 100 * $days / $perYear, 2);

            return ['customer' => $c, 'deposit' => (float) $c->deposit_held, 'days' => $days, 'amount' => $amount, 'credited' => $stored[$c->id] ?? null];
        })->filter(fn ($r) => $r && $r['amount'] > 0)->values();
    }
}
