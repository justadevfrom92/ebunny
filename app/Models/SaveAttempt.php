<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A save offer made to a customer before a move-out or cancel, and whether they stayed. */
class SaveAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(SaveOffer::class, 'save_offer_id');
    }
}
