<?php

namespace App\Console\Commands;

use App\Models\SupportTicket;
use App\Support\TicketAutoAssign;

/** Every 5 minutes: give new unassigned tickets to the right person (config corral.tickets.auto_assign). */
class TicketAutoAssignCommand extends TrackedCommand
{
    protected $signature = 'et:ticket-auto-assign {--user= : ID of the admin who ran it}';

    protected $description = 'Give new unassigned tickets to the agent with the fewest open tickets for that topic';

    protected function work(): array
    {
        if (! config('corral.tickets.auto_assign')) {
            return ['OK', 'Auto-assign is off (TICKET_AUTO_ASSIGN).'];
        }
        $n = 0;
        $left = 0;
        SupportTicket::where('status', 'new')->whereNull('assigned_to')->orderBy('created_at')->each(function (SupportTicket $t) use (&$n, &$left) {
            TicketAutoAssign::assign($t) ? $n++ : $left++;
        });

        return ['OK', ($n ? $n.' '.str('ticket')->plural($n).' assigned.' : 'Nothing to assign.').($left ? ' '.$left.' left in Unassigned (nobody free for that topic).' : '')];
    }
}
