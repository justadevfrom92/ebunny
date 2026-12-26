<?php

namespace App\Support;

use App\Models\RangerAgent;
use App\Models\SupportTicket;

/**
 * Auto-assign (config corral.tickets.auto_assign): a new unassigned ticket goes to the active agent or manager who
 * takes its topic (Ranger → Team; no topics picked = all), isn't Away or Out of Office, with the fewest open tickets and under max_open.
 * Ties go to whoever was given a ticket longest ago. Nobody free: it stays in Unassigned.
 */
class TicketAutoAssign
{
    public static function pick(SupportTicket $t): ?RangerAgent
    {
        $open = SupportTicket::active()->whereNotNull('assigned_to')->selectRaw('assigned_to, count(*) n')->groupBy('assigned_to')->pluck('n', 'assigned_to');
        $last = SupportTicket::whereNotNull('auto_assigned_at')->selectRaw('assigned_to, max(auto_assigned_at) at')->groupBy('assigned_to')->pluck('at', 'assigned_to');

        return RangerAgent::with('user')->where('active', true)->whereIn('level', ['agent', 'manager'])->get()
            ->filter(fn ($a) => $a->user?->active && ! $a->user->skipsAutoAssign() && (! $a->topics || in_array($t->topic, $a->topics, true)))
            ->filter(fn ($a) => ($open[$a->user_id] ?? 0) < config('corral.tickets.max_open'))
            ->sortBy(fn ($a) => [(int) ($open[$a->user_id] ?? 0), (string) ($last[$a->user_id] ?? '')])
            ->first();
    }

    public static function assign(SupportTicket $t): ?RangerAgent
    {
        if ($t->assigned_to || $t->status !== 'new' || ! $a = self::pick($t)) {
            return null;
        }
        $n = SupportTicket::active()->where('assigned_to', $a->user_id)->count();
        $t->update(['assigned_to' => $a->user_id, 'auto_assigned_at' => now()]);
        $t->post('system', 'Auto-assigned to '.$a->user->name.' ('.(SupportTicket::TOPICS[$t->topic] ?? $t->topic).'; they had '.$n.' open).');

        return $a;
    }
}
