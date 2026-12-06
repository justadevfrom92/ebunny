<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A note for the next shift (My Work → Shift Handoff): everyone who can open its app sees it for 2 days, until they click Got it. */
class HandoffNote extends Model
{
    public const DAYS = 2;

    protected $guarded = ['id'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'handoff_reads')->withPivot('read_at');
    }

    /** Notes for $u: their apps, the last 2 days, not theirs, not read yet. */
    public function scopeFor(Builder $q, User $u): void
    {
        $apps = array_keys($u->apps());
        $q->whereIn('app', $apps ?: ['-'])->where('created_at', '>=', now()->subDays(self::DAYS))
            ->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', $u->id))
            ->whereDoesntHave('readers', fn ($r) => $r->where('users.id', $u->id));
    }
}
