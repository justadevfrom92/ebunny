<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\CashReport;
use Illuminate\Support\Facades\Mail;

/** Each morning: yesterday's daily cash report to everyone who asked for it (Caboose → Daily Cash). */
class CashReportCommand extends TrackedCommand
{
    protected $signature = 'et:cash-report {--user= : ID of the admin who ran it}';

    protected $description = 'Email yesterday\'s daily cash report';

    protected function work(): array
    {
        $to = User::where('active', true)->where('cash_report_email', true)->get()->filter(fn ($u) => $u->hasPerm('caboose') && $u->email);
        if ($to->isEmpty()) {
            return ['OK', 'Nobody has asked for the daily cash email.'];
        }
        $r = CashReport::day(today('America/Chicago')->subDay());
        $body = CashReport::text($r)."\n\nSee it in Caboose: ".route('caboose.cash', ['day' => $r['day']->toDateString()])."\n";
        foreach ($to as $u) {
            Mail::raw($body, fn ($m) => $m->to($u->email)->subject('Daily cash: '.$r['day']->format('n/j/Y').' net $'.number_format($r['net'], 2)));
        }

        return ['OK', 'Daily cash for '.$r['day']->format('n/j').' sent to '.$to->count().'.'];
    }
}
