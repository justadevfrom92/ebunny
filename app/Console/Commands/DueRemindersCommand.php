<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\AccountActions;
use App\Support\BillingChoices;
use App\Support\CustomerReminders;
use App\Support\CustomerText;

/** Daily: remind customers who asked (My Account → View Bills) N days before their bill is due. Not on AutoPay, something owed, once per due date. */
class DueRemindersCommand extends TrackedCommand
{
    protected $signature = 'et:due-reminders {--user= : ID of the admin who ran it}';

    protected $description = 'Remind customers before their bill is due (the days they picked)';

    protected function work(): array
    {
        $n = 0;
        // AutoPay customers aren't reminded, unless they skipped AutoPay for this bill
        Customer::whereNotNull('due_reminder_days')->where(fn ($q) => $q->where('autopay', false)->orWhereNotNull('autopay_skip_due'))->where('balance', '>', 0)->each(function (Customer $c) use (&$n) {
            $due = BillingChoices::nextDue($c);
            if ($c->autopay && ! BillingChoices::autopaySkipped($c, $due)) {
                return;
            }
            if (! $due || (int) today()->diffInDays($due, false) !== $c->due_reminder_days || ($c->due_reminded_for && $c->due_reminded_for->isSameDay($due))) {
                return;
            }
            $text = CustomerText::get($c, 'due_reminder', ['amount' => number_format((float) $c->balance, 2), 'date' => $due->format('l, F j'), 'url' => route('myaccount.pay')]);
            $a = new AccountActions($c, null, 'System');
            CustomerReminders::textable($c) ? $a->alert('SMS', 'Due date reminder', $text) : ($c->email ? $a->alert('Email', 'Due date reminder', $text) : null);
            $c->forceFill(['due_reminded_for' => $due])->saveQuietly();
            $n++;
        });

        return ['OK', $n ? $n.' due date '.str('reminder')->plural($n).' sent.' : 'No due date reminders today.'];
    }
}
