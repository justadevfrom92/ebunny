<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The average prices printed on a plan's EFL for one utility area (Astro → EFL Price Check). */
class EflPrice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kwh500' => 'float', 'kwh1000' => 'float', 'kwh2000' => 'float', 'effective_on' => 'date'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
