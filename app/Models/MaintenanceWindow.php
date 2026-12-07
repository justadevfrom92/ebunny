<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Planned maintenance (Lando → Maintenance Mode): while on, My Account and sign-up show a maintenance page. */
class MaintenanceWindow extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ends_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    public function isOn(): bool
    {
        return ! $this->ended_at && (! $this->ends_at || $this->ends_at->isFuture());
    }

    /** The maintenance going on now, if any. */
    public static function current(): ?self
    {
        return self::whereNull('ended_at')->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->latest('id')->first();
    }
}
