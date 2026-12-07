<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A win-back email that went to a former customer (one per offer per customer). */
class WinBackSend extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function contactLog(): BelongsTo
    {
        return $this->belongsTo(ContactLog::class);
    }
}
