<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Staff time off (Account → Schedule): asked → approved or denied by a Lead; approved days show on the schedule. */
class TimeOffRequest extends Model
{
    public const STATUSES = ['asked' => ['Waiting on a Lead', 'warn'], 'approved' => ['Approved', 'ok'], 'denied' => ['Not approved', 'bad'], 'cancelled' => ['Cancelled', '']];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'decided_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function days(): int
    {
        return (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }

    public function range(): string
    {
        return $this->starts_on->isSameDay($this->ends_on) ? $this->starts_on->format('D n/j') : $this->starts_on->format('D n/j').' – '.$this->ends_on->format('D n/j');
    }
}
