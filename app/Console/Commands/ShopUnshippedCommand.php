<?php

namespace App\Console\Commands;

use App\Support\ShopFollowUps;

/** Alert Corral about Shop orders that haven't shipped (config/shop.php sets the hours and days). */
class ShopUnshippedCommand extends TrackedCommand
{
    protected $signature = 'et:shop-unshipped {--user= : ID of the admin who ran it}';

    protected $description = 'Alert Corral about Shop orders that have not shipped';

    protected function work(): array
    {
        $list = ShopFollowUps::unshipped();
        foreach ($list as $item) {
            ShopFollowUps::alertUnshipped($item);
        }

        return ['OK', $list->count().' '.str('unshipped order')->plural($list->count()).'.'];
    }
}
