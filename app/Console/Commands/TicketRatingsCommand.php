<?php

namespace App\Console\Commands;

use App\Models\SupportTicket;
use App\Services\AccountActions;
use App\Support\CustomerText;
use Illuminate\Support\Facades\URL;

/**
 * After a ticket is solved (and has stayed solved for config corral.tickets.rating_ask_after_hours), text the customer
 * a link to rate it, or email it when there's no mobile number. Once per ticket; not for tickets already rated.
 */
class TicketRatingsCommand extends TrackedCommand
{
    protected $signature = 'et:ticket-ratings {--user= : ID of the admin who ran it}';

    protected $description = 'Text or email customers a rating link after their ticket is solved';

    protected function work(): array
    {
        $sent = 0;
        SupportTicket::with('customer')->where('status', 'solved')->whereNull('rating')->whereNull('rating_asked_at')->whereNotNull('customer_id')
            ->whereBetween('solved_at', [now()->subDays(3), now()->subHours(config('corral.tickets.rating_ask_after_hours'))])
            ->each(function (SupportTicket $t) use (&$sent) {
                $c = $t->customer;
                $link = URL::temporarySignedRoute('ticket.rate', now()->addDays(14), ['ticket' => $t->id]);
                $channel = $c->phone ? 'SMS' : 'Email';
                (new AccountActions($c, null, 'System'))->alert($channel, 'Ticket rating', CustomerText::get($c, 'ticket_rating', ['number' => $t->number(), 'link' => $link]));
                $t->update(['rating_asked_at' => now()]);
                $t->post('system', 'Asked the customer to rate this by '.($channel === 'SMS' ? 'text' : 'email').'.');
                $sent++;
            });

        return ['OK', $sent ? $sent.' rating '.str('request')->plural($sent).' sent.' : 'No solved tickets to ask about.'];
    }
}
