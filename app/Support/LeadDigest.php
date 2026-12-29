<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\Callback;
use App\Models\OrderRejection;
use App\Models\RatingFollowup;
use App\Models\ReportRun;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

/** Lead morning digest: one email each weekday with the counts of what's waiting on Leads, each with a link */
class LeadDigest
{
    /** [label, count, url] rows; only the ones with something waiting */
    public static function lines(): array
    {
        $rows = [
            ['Bad ticket ratings to follow up', RatingFollowup::where('status', 'open')->count(), 'ranger.bad-ratings'],
            ['Overdue call backs', Callback::where('status', 'open')->where('call_at', '<', now())->count(), 'corral.callbacks'],
            ['Missed calls with no call back yet', MissedCalls::waiting()->count(), 'corral.missed-calls'],
            ['Rejected orders to fix', OrderRejection::where('status', 'open')->count(), 'corral.rejections'],
            ['Exports waiting for approval', ReportRun::where('approval', 'waiting')->count(), 'corral.export-approvals'],
            ['Tickets past their reply deadline', SupportTicket::whereIn('status', ['new', 'open'])->get()->filter(fn ($t) => $t->overdueHours() !== null)->count(), 'ranger.tickets'],
        ];

        return collect($rows)->filter(fn ($r) => $r[1] > 0 && Route::has($r[2]))
            ->map(fn ($r) => [$r[0], $r[1], route($r[2])])->values()->all();
    }

    public static function send(): int
    {
        $lines = self::lines();
        $leads = User::where('active', true)->get()->filter(fn ($u) => $u->isLead() && $u->wantsNotification('lead_digest'));
        $body = $lines ? collect($lines)->map(fn ($l) => '• '.$l[0].': '.$l[1]."\n  ".$l[2])->implode("\n") : 'Nothing is waiting on Leads this morning.';
        foreach ($leads as $u) {
            Mail::raw('Good morning '.$u->name.",\n\n".$body."\n\n— ".config('brand.name'), fn ($m) => $m->to($u->email)->subject('Lead digest for '.now('America/Chicago')->format('l, M j')));
        }
        if ($lines) {
            AdminNotification::notify($leads, 'lead_digest', 'Morning digest: '.collect($lines)->sum(1).' items waiting', collect($lines)->map(fn ($l) => $l[0].' '.$l[1])->implode(' · '), $lines[0][2]);
        }

        return $leads->count();
    }
}
