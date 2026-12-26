<?php

namespace App\Support;

use App\Models\QuizAttempt;
use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * New hire checklist (Account → Staff Coaching): the steps in config corral.new_hire_steps. Steps with an "auto" check tick
 * themselves when the system sees it done; the others a Lead ticks.
 */
class NewHireChecklist
{
    /** [key => ['label', 'auto' => bool, 'done' => bool, 'when' => ?Carbon, 'by' => ?string]] */
    public static function for(User $u): array
    {
        $manual = DB::table('onboarding_steps')->leftJoin('users', 'users.id', '=', 'onboarding_steps.done_by')->where('user_id', $u->id)->whereNotNull('done_at')
            ->get(['step', 'done_at', 'users.name as by'])->keyBy('step');
        $items = DB::table('training_items')->count();
        $out = [];
        foreach (config('corral.new_hire_steps') as $key => [$label, $auto]) {
            $done = match ($auto) {
                'signed_in' => $u->last_login_at !== null,
                'two_step' => $u->hasTwoStep(),
                'phone_ext' => filled($u->phone_ext),
                'shift' => StaffShift::where('user_id', $u->id)->exists(),
                'training' => $items > 0 && DB::table('training_progress')->where('user_id', $u->id)->whereNotNull('done_at')->count() >= $items,
                'quiz' => QuizAttempt::where('user_id', $u->id)->get()->contains(fn ($a) => $a->percent() >= (int) config('corral.new_hire_quiz_percent')),
                default => isset($manual[$key]),
            };
            $out[$key] = ['label' => $label, 'auto' => $auto !== null, 'done' => $done,
                'when' => isset($manual[$key]) ? Carbon::parse($manual[$key]->done_at) : null, 'by' => $manual[$key]->by ?? null];
        }

        return $out;
    }

    public static function progress(User $u): array
    {
        $all = self::for($u);

        return [collect($all)->where('done', true)->count(), count($all)];
    }
}
