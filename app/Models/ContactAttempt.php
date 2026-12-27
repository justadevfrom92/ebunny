<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** One try to reach a customer by call, text or email, and how it went (Corral account page → Contact Attempts). */
class ContactAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Tries today (Central time): logged attempts plus outbound phone calls */
    public static function today(Customer $c): int
    {
        $start = Carbon::now('America/Chicago')->startOfDay()->utc();

        return self::where('customer_id', $c->id)->where('created_at', '>=', $start)->count()
            + Phonecall::where('customer_id', $c->id)->where('direction', 'outbound')->where('started_at', '>=', $start)->count();
    }
}
