<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A switch hold on an ESIID (from the utility: tampering, unpaid balance with another provider…): no move-in or switch until released */
class EsiidHold extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['placed_on' => 'date', 'released_on' => 'date'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($q): void
    {
        $q->whereNull('released_on');
    }
}
