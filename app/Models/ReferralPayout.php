<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The Refer-a-Friend bill credit, given once per friend: the same amount to the friend and to the customer who referred them. */
class ReferralPayout extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'float'];
    }

    public function friend(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'friend_id');
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referrer_id');
    }
}
