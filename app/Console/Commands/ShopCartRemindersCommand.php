<?php

namespace App\Console\Commands;

use App\Support\ShopFollowUps;

/** Email a reminder for Shop carts left on an account (config/shop.php sets the hours and days). */
class ShopCartRemindersCommand extends TrackedCommand
{
    protected $signature = 'et:shop-cart-reminders {--user= : ID of the admin who ran it}';

    protected $description = 'Email a reminder for Shop carts left on an account';

    protected function work(): array
    {
        $list = ShopFollowUps::cartsToRemind();
        foreach ($list as $item) {
            ShopFollowUps::remindCart($item);
        }

        return ['OK', $list->count().' '.str('cart reminder')->plural($list->count()).'.'];
    }
}
