<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A past-due step already done for a bill (config billing.past_due.steps), so each happens once. */
class PastDueNotice extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
