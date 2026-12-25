<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\RangerAgent;
use App\Models\SupportTicket;
use App\Models\User;

/** Ranger managers hear once (per wait) about a ticket whose customer has waited too long for a staff reply. */
class TicketEscalationsCommand extends TrackedCommand
{
    protected $signature = 'et:ticket-escalations {--user= : ID of the admin who ran it}';

    protected $description = 'Tell Ranger managers about tickets waiting too long for a reply';

    protected function work(): array
    {
        $managers = User::whereIn('id', RangerAgent::where('active', true)->whereIn('level', ['manager', 'company_admin'])->pluck('user_id'))->get();
        $n = 0;
        SupportTicket::with('assignee')->whereIn('status', ['new', 'open'])->each(function (SupportTicket $t) use ($managers, &$n) {
            $since = $t->waitingSince();
            $hours = $t->overdueHours();
            if (! $hours || ($t->escalated_at && $t->escalated_at->gte($since))) {
                return;   // not late, or already told about this wait
            }
            AdminNotification::notify($managers, 'ticket_late', 'Ticket '.$t->number().' waiting '.$hours.' hours',
                $t->subject.' · '.($t->assignee ? 'with '.$t->assignee->name : 'nobody has it'), route('ranger.tickets.show', $t));
            $t->update(['escalated_at' => now()]);
            $t->post('system', 'Waiting '.$hours.' hours for a reply: Ranger managers were told.');
            $n++;
        });

        return ['OK', $n ? $n.' late '.str('ticket')->plural($n).' sent to managers.' : 'No tickets waiting too long.'];
    }
}
