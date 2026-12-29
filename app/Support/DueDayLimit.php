<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;

/**
 * How often a customer's bill due date can be changed: up to 3 times in a calendar year and 9 times overall
 * (config billing.due_day_changes). Counts changes made in My Account and by staff.
 */
class DueDayLimit
{
    public static function perYear(): int
    {
        return (int) config('billing.due_day_changes.per_year', 3);
    }

    public static function total(): int
    {
        return (int) config('billing.due_day_changes.total', 9);
    }

    public static function usedThisYear(Customer $c): int
    {
        return DB::table('due_day_changes')->where('customer_id', $c->id)->where('created_at', '>=', now()->startOfYear())->count();
    }

    public static function usedTotal(Customer $c): int
    {
        return DB::table('due_day_changes')->where('customer_id', $c->id)->count();
    }

    /** Changes left right now (the smaller of this year's and the overall allowance) */
    public static function left(Customer $c): int
    {
        return max(0, min(self::perYear() - self::usedThisYear($c), self::total() - self::usedTotal($c)));
    }

    /** Why a change is refused, or null when it's allowed */
    public static function refusal(Customer $c): ?string
    {
        if (self::usedTotal($c) >= self::total()) {
            return 'The due date has already been changed '.self::total().' times, the most allowed for an account.';
        }
        if (self::usedThisYear($c) >= self::perYear()) {
            return 'The due date has already been changed '.self::perYear().' times this year. It can be changed again starting '.now()->addYear()->startOfYear()->format('F j, Y').'.';
        }

        return null;
    }

    public static function record(Customer $c, ?int $from, int $to, string $by): void
    {
        DB::table('due_day_changes')->insert(['customer_id' => $c->id, 'from_day' => $from, 'to_day' => $to, 'changed_by' => $by, 'created_at' => now()]);
    }
}
