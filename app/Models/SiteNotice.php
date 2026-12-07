<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A banner across the top of the website and My Account (Lando → Outage Banner). At most one is on. */
class SiteNotice extends Model
{
    public const TONES = ['outage' => 'Outage (red)', 'info' => 'Notice (blue)'];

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

    /** On now: not turned off, and its end time (if any) hasn't passed. */
    public function isOn(): bool
    {
        return ! $this->ended_at && (! $this->ends_at || $this->ends_at->isFuture());
    }

    /** The ZIP codes (or starts of them, like 770) it's about; none = everywhere. */
    public function zipList(): array
    {
        return array_values(array_filter(preg_split('/[\s,]+/', (string) $this->zips)));
    }

    /** Is this ZIP in the outage area? */
    public function covers(string $zip): bool
    {
        $list = $this->zipList();

        return ! $list || collect($list)->contains(fn ($z) => str_starts_with($zip, $z));
    }

    /** The banner showing on the website now, if any. */
    public static function current(): ?self
    {
        return self::whereNull('ended_at')->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->latest('id')->first();
    }
}
