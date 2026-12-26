<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\CoachingNote;
use Illuminate\Support\Str;

/** Each morning: Leads are told about coaching follow-ups they set for today. */
class CoachingFollowUpsCommand extends TrackedCommand
{
    protected $signature = 'et:coaching-follow-ups {--user= : ID of the admin who ran it}';

    protected $description = 'Tell Leads about coaching follow-ups due today';

    protected function work(): array
    {
        $due = CoachingNote::with(['author', 'user'])->whereDate('follow_up_on', today()->toDateString())->whereNotNull('author_id')->get();
        foreach ($due as $n) {
            AdminNotification::notify($n->author, 'coaching', 'Coaching follow-up: '.$n->user->name, Str::limit($n->body, 160), route('admin.coaching.show', $n->user_id));
        }

        return ['OK', $due->count() ? $due->count().' follow-up '.str('reminder')->plural($due->count()).' sent.' : 'No follow-ups due today.'];
    }
}
