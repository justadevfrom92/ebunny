<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\ContractLetter;
use App\Models\User;
use App\Support\ContractLetters;

/**
 * Daily: Leads are told about contract letters printed but not marked mailed after config corral.contract_letter_remind_days
 * (each letter once), and letters still not printed for contracts ending within that many days of the letter window closing.
 */
class ContractLetterRemindersCommand extends TrackedCommand
{
    protected $signature = 'et:contract-letter-reminders {--user= : ID of the admin who ran it}';

    protected $description = 'Remind Leads about contract letters not mailed';

    protected function work(): array
    {
        $days = (int) config('corral.contract_letter_remind_days');
        $printed = ContractLetter::whereNull('mailed_at')->whereNull('reminded_at')->where('printed_at', '<=', now()->subDays($days))->get();
        $late = ContractLetters::due()->whereDate('contract_end', '<=', today()->addDays((int) config('corral.contract_letter_days') - $days))->count();
        if ($printed->isEmpty() && ! $late) {
            return ['OK', 'Nothing waiting.'];
        }
        $parts = array_filter([$printed->count() ? $printed->count().' printed '.$days.'+ days ago and not marked mailed' : null, $late ? $late.' not printed yet, '.$days.'+ days into the letter window' : null]);
        AdminNotification::notify(User::where('active', true)->get()->filter(fn ($u) => $u->isLead()), 'contract_letters', 'Contract letters not mailed', ucfirst(implode('; ', $parts)).'.', route('corral.contract-letters'));
        ContractLetter::whereIn('id', $printed->pluck('id'))->update(['reminded_at' => now()]);

        return ['OK', ucfirst(implode('; ', $parts)).'.'];
    }
}
