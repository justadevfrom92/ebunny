<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\WeeklyKpis;
use Illuminate\Support\Facades\Mail;

/** Monday morning: last week's numbers emailed to every active Lead. */
class WeeklyKpisCommand extends TrackedCommand
{
    protected $signature = 'et:weekly-kpis {--user= : ID of the admin who ran it}';

    protected $description = 'Email last week\'s numbers to Leads';

    protected function work(): array
    {
        $week = now()->subWeek()->startOfWeek();
        $leads = User::where('active', true)->whereNotNull('email')->get()->filter(fn ($u) => $u->isLead());
        $body = WeeklyKpis::email($week);
        foreach ($leads as $u) {
            Mail::raw($body, fn ($m) => $m->to($u->email, $u->name)->subject(config('brand.name').' weekly numbers: week of '.$week->format('M j')));
        }

        return ['OK', 'Sent to '.$leads->count().' '.str('Lead')->plural($leads->count()).'.'];
    }
}
