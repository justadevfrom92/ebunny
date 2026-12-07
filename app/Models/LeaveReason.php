<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer leaving (Move Out), and why: Rodeo → Leaving Reasons. */
class LeaveReason extends Model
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

    public function label(): string
    {
        return config('corral.leave_reasons')[$this->reason] ?? $this->reason;
    }

    /** Record it (reason defaults to "Didn't say"). */
    public static function record(Customer $c, ?string $reason, ?string $comment, string $via, ?User $by = null): self
    {
        $reason = array_key_exists((string) $reason, config('corral.leave_reasons')) ? $reason : 'none';

        return self::create(['customer_id' => $c->id, 'reason' => $reason, 'comment' => $comment ?: null, 'via' => $via, 'user_id' => $by?->id, 'created_at' => now()]);
    }
}
