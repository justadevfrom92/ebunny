<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person's shift on one day (Account → Schedule). Times are Central. */
class StaffShift extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function swaps(): HasMany
    {
        return $this->hasMany(ShiftSwap::class);
    }

    /** "8 AM–4:30 PM" */
    public function hours(): string
    {
        $f = fn ($t) => ltrim(\DateTime::createFromFormat('H:i', $t)->format(str_ends_with($t, ':00') ? 'g A' : 'g:i A'), '0');

        return $f($this->start_time).'–'.$f($this->end_time);
    }
}
