<?php

namespace App\Console\Commands;

use App\Support\DeliveryChargeNotices;

/** Daily: tell customers in a utility area about a delivery charge change coming up (Lando → Fees). */
class DeliveryChangeNoticesCommand extends TrackedCommand
{
    protected $signature = 'et:delivery-change-notices {--user= : ID of the admin who ran it}';

    protected $description = 'Tell customers about an upcoming utility delivery charge change';

    protected function work(): array
    {
        $n = DeliveryChargeNotices::send();

        return ['OK', $n ? $n.' delivery charge '.str('notice')->plural($n).' sent.' : 'No new delivery charge notices to send.'];
    }
}
