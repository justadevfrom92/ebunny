<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Why the utility rejected a switch or move-in, and what was done about it (Corral → Rejected Orders). */
class OrderRejection extends Model
{
    public const STATUSES = ['open' => ['Needs a fix', 'bad'], 'resent' => ['Fixed and resent', 'ok'], 'cancelled' => ['Cancelled', 'info']];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** How to fix it (config corral.rejections) */
    public function fix(): string
    {
        return config('corral.rejections.'.$this->reason) ?? '';
    }
}
