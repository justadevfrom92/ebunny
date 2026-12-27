<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A new sign-up held for a look before its order goes to the utility (Corral → Sign-up Review). */
class SignupReview extends Model
{
    public const STATUSES = ['open' => ['Held', 'warn'], 'cleared' => ['OK to send', 'ok'], 'stopped' => ['Not sending', 'bad']];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'reviewed_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** True while the account's order must not go to the utility */
    public static function holds(Customer $c): bool
    {
        return self::where('customer_id', $c->id)->where('status', 'open')->exists();
    }
}
