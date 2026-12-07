<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\CrmActivity;
use App\Models\User;

/**
 * Each morning: everyone with overdue CRM follow-ups (set by them, or on leads they own) gets a notification, and the
 * Leads get one with the team's overdue follow-ups.
 */
class FollowUpAlerts extends TrackedCommand
{
    protected $signature = 'et:follow-up-alerts {--user= : ID of the admin who ran it}';

    protected $description = 'Notify staff and Leads about overdue CRM follow-ups';

    protected function work(): array
    {
        $overdue = CrmActivity::with('lead')->whereNotNull('due_on')->whereNull('done_at')->where('due_on', '<', today())->get();
        if ($overdue->isEmpty()) {
            return ['OK', 'No overdue follow-ups.'];
        }
        $byPerson = $overdue->groupBy(fn ($t) => $t->lead?->owner_id ?? $t->user_id)->filter(fn ($l, $uid) => $uid);
        foreach ($byPerson as $uid => $list) {
            if ($u = User::where('active', true)->find($uid)) {
                $oldest = (int) $list->min('due_on')->diffInDays(today());
                AdminNotification::notify($u, 'follow-up', $list->count().' overdue '.str('follow-up')->plural($list->count()),
                    'The oldest is '.$oldest.' '.str('day')->plural($oldest).' late: '.$list->sortBy('due_on')->first()->subject, route('corral.crm.tasks'));
            }
        }
        $leads = User::with('role')->where('active', true)->get()->filter->isLead();
        $oldest = (int) $overdue->min('due_on')->diffInDays(today());
        AdminNotification::notify($leads, 'follow-up', 'Team: '.$overdue->count().' overdue '.str('follow-up')->plural($overdue->count()),
            $byPerson->count().' '.str('person')->plural($byPerson->count()).' behind; the oldest is '.$oldest.' '.str('day')->plural($oldest).' late.', route('corral.crm.tasks', ['who' => 'all']));

        return ['OK', $overdue->count().' overdue follow-ups: '.$byPerson->count().' staff and '.$leads->count().' Leads notified.'];
    }
}
