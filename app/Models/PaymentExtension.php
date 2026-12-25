<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A bill's due date pushed back once (My Account → View Bills, or Corral) */
class PaymentExtension extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date'];
    }
}
