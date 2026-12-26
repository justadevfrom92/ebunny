<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something staff can offer a customer who wants to leave, for the leave reasons it fits (Corral → Save Offers). */
class SaveOffer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'active' => 'boolean', 'credit' => 'float'];
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(SaveAttempt::class);
    }

    /** Active offers for a leave reason (all active ones when the reason isn't known) */
    public static function for(?string $reason)
    {
        return self::where('active', true)->orderBy('name')->get()->filter(fn ($o) => ! $reason || in_array($reason, $o->reasons ?? [], true))->values();
    }
}
