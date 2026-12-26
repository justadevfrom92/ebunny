<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Holiday;
use App\Services\AccountActions;
use App\Support\BillingChoices;
use App\Support\CustomerReminders;
use App\Support\CustomerText;

/**
 * Daily: a bill due on a holiday (Sheriff → Holidays, "moves due dates") is due the next business day. A few days before
 * the holiday (config billing.holiday_notice_days), customers who owe and aren't on AutoPay are told the new due date. Once per due date.
 */
class HolidayDueNoticesCommand extends TrackedCommand
{
    protected $signature = 'et:holiday-due-notices {--user= : ID of the admin who ran it}';

    protected $description = 'Tell customers when a holiday moves their due date';

    protected function work(): array
    {
        $days = (int) config('billing.holiday_notice_days');
        $holiday = Holiday::whereDate('date', today()->addDays($days)->toDateString())->where('move_due_dates', true)->first();
        if (! $holiday) {
            return ['OK', 'No due-date holiday in '.$days.' days.'];
        }
        $n = 0;
        Customer::where('autopay', false)->where('balance', '>', 0)->whereIn('status', config('corral.weather_statuses'))->each(function (Customer $c) use ($holiday, &$n) {
            $raw = BillingChoices::rawDue($c);
            if (! $raw || ! $raw->isSameDay($holiday->date)) {
                return;
            }
            $due = BillingChoices::nextDue($c);
            if ($c->holiday_notified_for && $c->holiday_notified_for->isSameDay($due)) {
                return;
            }
            $text = CustomerText::get($c, 'holiday_due', ['holiday' => $holiday->name, 'hday' => $holiday->date->format('l, F j'), 'amount' => number_format((float) $c->balance, 2),
                'date' => $due->format('l, F j'), 'url' => route('myaccount.pay')]);
            $a = new AccountActions($c, null, 'System');
            CustomerReminders::textable($c) ? $a->alert('SMS', 'Holiday due date', $text) : ($c->email ? $a->alert('Email', 'Holiday due date', $text) : null);
            $c->forceFill(['holiday_notified_for' => $due])->saveQuietly();
            $n++;
        });

        return ['OK', $n ? $n.' holiday due-date '.str('notice')->plural($n).' sent ('.$holiday->name.').' : 'Nobody\'s bill is due on '.$holiday->name.'.'];
    }
}
