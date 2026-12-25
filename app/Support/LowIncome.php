<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/** The low-income discount program (config billing.low_income): who's on it, who needs to re-certify. */
class LowIncome
{
    /** "$10.00 off each bill" or "$0.0100 off each kWh" */
    public static function label(): string
    {
        $a = (float) config('billing.low_income.amount');

        return config('billing.low_income.kind') === 'per_kwh' ? '$'.number_format($a, 4).' off each kWh' : '$'.number_format($a, 2).' off each bill';
    }

    public static function enrolled(): Builder
    {
        return Customer::whereNotNull('low_income_certified_on')->where('low_income_certified_on', '<=', today())->where('low_income_expires_on', '>=', today());
    }

    /** On it, ending within the reminder window, not reminded for this certification */
    public static function dueReminder(): Builder
    {
        return self::enrolled()->where('low_income_expires_on', '<=', today()->addDays(config('billing.low_income.remind_days')))->whereNull('low_income_reminded_on');
    }
}
