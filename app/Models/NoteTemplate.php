<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved note (Corral → Saved Notes): text staff reuse on accounts. Shared ones are for everyone; others only for
 * whoever wrote them. Placeholders in {braces} are filled from the account when it's used (see PLACEHOLDERS).
 */
class NoteTemplate extends Model
{
    public const PLACEHOLDERS = [
        '{first_name}' => 'Customer\'s first name', '{name}' => 'Customer\'s full name', '{account}' => 'Account number',
        '{balance}' => 'Current balance', '{due_date}' => 'Due date', '{plan}' => 'Plan name', '{phone}' => 'Phone on file',
        '{me}' => 'Your name', '{today}' => 'Today\'s date',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['shared' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeAvailableTo(Builder $q, User $u): Builder
    {
        return $q->where(fn ($w) => $w->where('shared', true)->orWhere('user_id', $u->id));
    }

    public function visibleTo(User $u): bool
    {
        return $this->shared || $this->user_id === $u->id;
    }

    /** The author, or a Lead for shared ones */
    public function editableBy(User $u): bool
    {
        return $this->user_id === $u->id || ($this->shared && $u->isLead());
    }

    public function fillFor(Customer $c, User $me): string
    {
        return strtr($this->body, [
            '{first_name}' => $c->first_name, '{name}' => $c->name, '{account}' => $c->account,
            '{balance}' => '$'.number_format((float) $c->balance, 2), '{due_date}' => $c->due_date?->format('n/j/Y') ?? 'no due date',
            '{plan}' => $c->plan?->name ?? 'no plan', '{phone}' => (string) $c->phone, '{me}' => $me->name, '{today}' => today()->format('n/j/Y'),
        ]);
    }
}
