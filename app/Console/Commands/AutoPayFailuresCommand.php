<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\AccountActions;
use App\Support\AutoPayFailures;

/** Daily, after AutoPay runs: tell customers whose AutoPay failed 3 times in a row (one email and one text per run of failures). */
class AutoPayFailuresCommand extends TrackedCommand
{
    protected $signature = 'et:autopay-failures {--user= : ID of the admin who ran it}';

    protected $description = 'Tell customers when AutoPay failed several times in a row';

    protected function work(): array
    {
        $sent = 0;
        Customer::whereHas('payments', fn ($q) => $q->where('kind', 'AutoPay')->where('status', 'Failed'))->chunkById(200, function ($customers) use (&$sent) {
            foreach ($customers as $c) {
                if (! AutoPayFailures::due($c)) {
                    continue;
                }
                $streak = AutoPayFailures::streak($c);
                $text = AutoPayFailures::message($c);
                $actions = new AccountActions($c, null, 'System');
                $actions->alert('Email', 'AutoPay - Failed', $text);
                if ($c->phone) {
                    $actions->alert('SMS', 'AutoPay - Failed', $text);   // routine: inside their text window
                }
                $c->forceFill(['autopay_notice_payment_id' => $streak->first()->id])->saveQuietly();
                $c->notes()->create(['author' => 'System', 'category' => 'Billing', 'action' => 'AutoPay Failed', 'priority' => 'Medium',
                    'body' => 'AutoPay failed '.$streak->count().' times in a row (last on '.$streak->first()->paid_on?->format('n/j/Y').'). Customer emailed'.($c->phone ? ' and texted' : '').' a link to pay.']);
                $sent++;
            }
        });

        return ['OK', $sent ? $sent.' '.str('customer')->plural($sent).' told about failed AutoPay.' : 'No AutoPay failing '.config('corral.autopay_failures').' times in a row.'];
    }
}
