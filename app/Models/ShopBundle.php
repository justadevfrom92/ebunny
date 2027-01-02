<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Products sold together for less (Corral → Products → Bundles): the savings come off when every item is in the cart. */
class ShopBundle extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['skus' => 'array', 'savings' => 'decimal:2', 'active' => 'boolean'];
    }
}
