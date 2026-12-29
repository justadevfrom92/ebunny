<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Sheriff → Policy Updates: a policy change staff confirm they've read (roles = which roles; null = everyone) */
class PolicyUpdate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['roles' => 'array'];
    }

    public function reads(): HasMany
    {
        return $this->hasMany(PolicyRead::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeFor(Builder $q, User $u): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('roles')->orWhere('roles', 'like', '%"'.$u->role_id.'"%')->orWhere('roles', 'like', '%['.$u->role_id.']%')
            ->orWhere('roles', 'like', '%,'.$u->role_id.',%')->orWhere('roles', 'like', '%['.$u->role_id.',%')->orWhere('roles', 'like', '%,'.$u->role_id.']%'));
    }

    /** Updates $u hasn't confirmed yet (only ones posted after they started) */
    public static function unreadFor(User $u): Collection
    {
        return self::for($u)->where('created_at', '>=', $u->created_at ?? now()->subYears(5))
            ->whereDoesntHave('reads', fn ($r) => $r->where('user_id', $u->id))->latest()->get();
    }

    /** Active staff this update is for */
    public function audience(): Collection
    {
        return User::where('active', true)->when($this->roles, fn ($q) => $q->whereIn('role_id', $this->roles))->orderBy('name')->get();
    }
}
