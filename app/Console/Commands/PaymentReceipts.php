<?php

namespace App\Console\Commands;

use App\Support\CustomerReminders;

/** Every 10 minutes: a text receipt for each successful payment (held until morning outside the customer's text hours). */
class PaymentReceipts extends TrackedCommand
{
    protected $signature = 'et:payment-receipts {--user= : ID of the admin who ran it}';

    protected $description = 'Text customers a receipt for each successful payment';

    protected function work(): array
    {
        $n = 0;
        CustomerReminders::receiptsDue()->chunkById(200, function ($payments) use (&$n) {
            foreach ($payments as $p) {
                CustomerReminders::receipt($p);
                $n++;
            }
        });

        return ['OK', $n ? $n.' payment '.str('receipt')->plural($n).' sent.' : 'No new payments.'];
    }
}
