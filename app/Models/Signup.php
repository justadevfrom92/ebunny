<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A website sign-up kept so it can be finished later: saved with "finish later", or kept once they reach the review
 * step. Card, password and SSN details are never saved here. Unfinished ones get one email with a link to pick up
 * where they left off (et:signup-follow-ups; Rodeo → Unfinished Sign-Ups).
 */
class Signup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'followed_up_at' => 'datetime'];
    }

    public const STEPS = ['address' => 'Address', 'plan' => 'Plan', 'about' => 'About you', 'review' => 'Review', 'submitted' => 'Finished'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Not finished, and not followed up yet */
    public function scopeUnfinished(Builder $q): Builder
    {
        return $q->whereNull('customer_id')->where('step', '!=', 'submitted')->whereNotNull('email');
    }

    /** Did they sign up since (with the same email, from another start)? */
    public function finishedElsewhere(): bool
    {
        return Customer::whereRaw('lower(email) = ?', [strtolower((string) $this->email)])->where('created_at', '>=', $this->created_at)->exists();
    }

    public function name(): string
    {
        return trim(($this->data['first_name'] ?? '').' '.($this->data['last_name'] ?? '')) ?: '—';
    }
}
