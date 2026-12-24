<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A free-form label on an account ("Medical device", "Landlord"), searchable from Customer Search. */
class CustomerTag extends Model
{
    protected $guarded = ['id'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Tidy what was typed: single spaces, at most 40 characters. */
    public static function clean(string $tag): string
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', $tag)), 0, 40);
    }

    /** Every tag in use, A to Z (for the Customer Search filter). */
    public static function inUse(): array
    {
        return self::query()->distinct()->orderBy('tag')->pluck('tag')->all();
    }
}
