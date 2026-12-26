<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone asks a coworker to take their shift; the coworker accepts; a Lead approves and the shift moves. */
class ShiftSwap extends Model
{
    public const STATUSES = ['asked' => ['Waiting on coworker', 'warn'], 'accepted' => ['Waiting on a Lead', 'warn'], 'approved' => ['Approved', 'ok'], 'declined' => ['Declined', 'bad'], 'cancelled' => ['Cancelled', '']];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(StaffShift::class, 'staff_shift_id');
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
