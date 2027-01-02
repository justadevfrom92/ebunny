<?php

namespace App\Console\Commands;

use App\Support\ShopFollowUps;

/** Email "Did your order arrive?" after Shop orders ship (config/shop.php sets the hours and days). */
class ShopArrivalChecksCommand extends TrackedCommand
{
    protected $signature = 'et:shop-arrival-checks {--user= : ID of the admin who ran it}';

    protected $description = 'Email "Did your order arrive?" after Shop orders ship';

    protected function work(): array
    {
        $list = ShopFollowUps::arrivalChecks();
        foreach ($list as $item) {
            ShopFollowUps::askArrival($item);
        }

        return ['OK', $list->count().' '.str('arrival email')->plural($list->count()).'.'];
    }
}
