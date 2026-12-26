<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A saved ticket reply (Ranger → Macros): the message, plus the status and topic the ticket is set to when it's sent. */
class TicketMacro extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['shared' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Shared ones, plus the person's own */
    public function scopeFor(Builder $q, User $u): Builder
    {
        return $q->where(fn ($w) => $w->where('shared', true)->orWhere('user_id', $u->id));
    }

    /** Spanish when the ticket's customer reads Spanish and the macro has a Spanish version */
    public function spanishFor(SupportTicket $t): bool
    {
        return filled($this->body_es) && $t->customer?->language === 'Spanish';
    }

    /** The message with the ticket's details filled in, in the customer's language when there's a version for it */
    public function render(SupportTicket $t, User $agent): string
    {
        return strtr($this->spanishFor($t) ? $this->body_es : $this->body, ['{first_name}' => Str::before((string) $t->name, ' ') ?: 'there', '{account}' => (string) ($t->customer?->account ?? ''),
            '{agent}' => Str::before($agent->name, ' '), '{ticket}' => '#'.$t->id]);
    }
}
