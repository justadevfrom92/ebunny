<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\User;
use App\Support\ServiceOrder;
use Illuminate\Support\Facades\Mail;

/** Mondays: Leads get the list of stuck switches and move-ins (Corral → Service Orders), by notification and email. */
class StuckOrdersWeeklyCommand extends TrackedCommand
{
    protected $signature = 'et:stuck-orders-weekly {--user= : ID of the admin who ran it}';

    protected $description = 'Weekly list of stuck service orders to Leads';

    protected function work(): array
    {
        $stuck = ServiceOrder::open()->filter(fn ($r) => $r['o']['stuck'] && ! $r['o']['rejected'])->values();
        if ($stuck->isEmpty()) {
            return ['OK', 'No stuck service orders.'];
        }
        $lines = $stuck->take(50)->map(fn ($r) => $r['c']->account.' '.$r['c']->name.': '.$r['o']['stuck'])->implode("\n");
        $leads = User::where('active', true)->get()->filter(fn ($u) => $u->isLead());
        $n = $stuck->count();
        AdminNotification::notify($leads, 'stuck_orders', $n.' stuck service '.str('order')->plural($n), $stuck->take(3)->map(fn ($r) => $r['c']->account)->implode(', ').($n > 3 ? ' and '.($n - 3).' more' : ''), route('corral.service-orders', ['show' => 'stuck']));
        foreach ($leads->filter(fn ($u) => $u->email) as $u) {
            Mail::raw('Hi '.str($u->name)->before(' ').",\n\n".$n.' service '.str('order')->plural($n)." are stuck this week:\n\n".$lines.($n > 50 ? "\n…and ".($n - 50).' more' : '')
                ."\n\nSee them all: ".route('corral.service-orders', ['show' => 'stuck'])."\n", fn ($m) => $m->to($u->email)->subject($n.' stuck service '.str('order')->plural($n).' this week'));
        }

        return ['OK', $n.' stuck '.str('order')->plural($n).' sent to '.$leads->count().' Leads.'];
    }
}
