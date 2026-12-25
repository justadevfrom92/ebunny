<?php

namespace App\Console\Commands;

use App\Models\SupportTicket;

/**
 * Hourly: a ticket waiting on the customer with no reply for config corral.tickets.auto_close_days is solved,
 * with a note to the customer that replying reopens it.
 */
class TicketAutoCloseCommand extends TrackedCommand
{
    protected $signature = 'et:ticket-auto-close {--user= : ID of the admin who ran it}';

    protected $description = 'Solve tickets that have waited on the customer too long';

    protected function work(): array
    {
        $days = (int) config('corral.tickets.auto_close_days');
        if ($days < 1) {
            return ['OK', 'Auto-close is off (TICKET_AUTO_CLOSE_DAYS).'];
        }
        $n = 0;
        SupportTicket::where('status', 'waiting')->where('last_activity_at', '<', now()->subDays($days))->each(function (SupportTicket $t) use ($days, &$n) {
            $t->post('agent', 'We haven\'t heard back in '.$days.' days, so we\'re marking this request solved. Just reply here if you still need help and it will reopen.', null, ['via' => 'portal']);
            $t->update(['status' => 'solved', 'solved_at' => now(), 'auto_closed_at' => now()]);
            $t->post('system', 'Solved automatically: waited on the customer '.$days.' days.');
            $n++;
        });

        return ['OK', $n ? $n.' '.str('ticket')->plural($n).' solved after '.$days.' days waiting.' : 'No tickets waiting too long on customers.'];
    }
}
