<?php

namespace App\Support;

use App\Models\Note;
use App\Models\Phonecall;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * After-call wrap-up time: from the end of an answered call to the note the same staff member saved on that
 * account (within config corral.wrap_up.max_minutes). Calls with no note in that time count as "no note".
 */
class WrapUp
{
    /** @return Collection<int, array{call: Phonecall, ended: Carbon, note: ?Note, seconds: ?int}> */
    public static function calls(int $days, ?int $userId = null): Collection
    {
        $max = (int) config('corral.wrap_up.max_minutes', 30);
        $calls = Phonecall::with('user')->whereNotNull('user_id')->whereNotNull('customer_id')->where('disposition', '!=', MissedCalls::DISPOSITION)
            ->where('started_at', '>=', now()->subDays($days))->when($userId, fn ($q, $u) => $q->where('user_id', $u))->orderBy('started_at')->get();
        if ($calls->isEmpty()) {
            return collect();
        }
        $notes = Note::whereIn('customer_id', $calls->pluck('customer_id')->unique())->whereIn('user_id', $calls->pluck('user_id')->unique())
            ->where('created_at', '>=', now()->subDays($days))->orderBy('created_at')->get(['id', 'customer_id', 'user_id', 'created_at'])
            ->groupBy(fn ($n) => $n->customer_id.'-'.$n->user_id);

        return $calls->map(function ($call) use ($notes, $max) {
            $ended = $call->started_at->copy()->addSeconds((int) $call->duration_sec);
            $note = ($notes[$call->customer_id.'-'.$call->user_id] ?? collect())
                ->first(fn ($n) => $n->created_at->gte($ended->copy()->subMinute()) && $n->created_at->lte($ended->copy()->addMinutes($max)));

            return ['call' => $call, 'ended' => $ended, 'note' => $note, 'seconds' => $note ? max(0, $ended->diffInSeconds($note->created_at, false)) : null];
        });
    }

    /** Per staff member: calls, calls with a note, average and longest wrap-up */
    public static function byStaff(int $days): Collection
    {
        return self::calls($days)->groupBy(fn ($r) => $r['call']->user_id)->map(function ($rows) {
            $secs = $rows->pluck('seconds')->filter(fn ($s) => $s !== null);

            return ['user' => $rows->first()['call']->user, 'calls' => $rows->count(), 'noted' => $secs->count(),
                'avg' => $secs->isEmpty() ? null : (int) round($secs->avg()), 'max' => $secs->max()];
        })->sortByDesc('avg')->values();
    }

    public static function label(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        return $seconds < 60 ? $seconds.'s' : intdiv($seconds, 60).'m '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).'s';
    }
}
