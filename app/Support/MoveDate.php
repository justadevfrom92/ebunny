<?php

namespace App\Support;

use App\Models\Customer;

/** A customer can change their own move-in / start date in My Account while the order hasn't gone to the utility yet and wasn't rejected. */
class MoveDate
{
    public static function changeable(Customer $c, ?array $order): bool
    {
        return $order && ! $order['rejected'] && ! $order['sent_on'] && str_starts_with((string) $c->status, 'Pending');
    }
}
