<?php

namespace App\Console\Commands;

use App\Support\CustomerReminders;

/** Daily: remind customers whose AutoPay card stops working soon (once per expiry date). */
class CardExpiring extends TrackedCommand
{
    protected $signature = 'et:card-expiring {--user= : ID of the admin who ran it}';

    protected $description = 'Remind customers when the card that pays with AutoPay is about to expire';

    protected function work(): array
    {
        $n = 0;
        foreach (CustomerReminders::cardsDue() as $m) {
            CustomerReminders::card($m);
            $n++;
        }

        return ['OK', $n ? $n.' card '.str('reminder')->plural($n).' sent.' : 'No AutoPay cards expiring soon.'];
    }
}
