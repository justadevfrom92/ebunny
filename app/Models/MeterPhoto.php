<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo of the meter a customer sent from My Account, with the reading they saw (Corral → Meter Photos) */
class MeterPhoto extends Model
{
    public const OUTCOMES = ['matches' => 'Matches our reads', 're-read' => 'Asked the utility to re-read', 'unreadable' => 'Can\'t read the photo'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['taken_on' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(CustomerFile::class, 'customer_file_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
