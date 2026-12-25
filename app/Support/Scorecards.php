<?php

namespace App\Support;

use App\Models\Callback;
use App\Models\ContactLog;
use App\Models\Note;
use App\Models\Phonecall;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What each staff member did in a date range: calls, texts, emails, notes, queue items fixed, call backs done. */
class Scorecards
{
    public const MEASURES = ['calls' => 'Calls', 'talk' => 'Avg. Call', 'texts' => 'Texts', 'emails' => 'Emails', 'notes' => 'Notes', 'fixed' => 'Queue Items Fixed', 'callbacks' => 'Call Backs Done'];

    public const PERIODS = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month', '30' => 'Last 30 days', 'last-month' => 'Last month'];

    /** [from, to] in UTC for a period key (Central time days). */
    public static function range(string $period): array
    {
        $tz = config('corral.text_hours.timezone');
        $now = now()->setTimezone($tz);
        [$from, $to] = match ($period) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'week' => [$now->copy()->startOfWeek(Carbon::MONDAY), $now->copy()->endOfDay()],
            '30' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            'last-month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
        };

        return [$from->setTimezone('UTC'), $to->setTimezone('UTC')];
    }

    /** One row per user id: the counts. */
    public static function counts(Carbon $from, Carbon $to, ?array $userIds = null): Collection
    {
        $by = fn ($q, string $col) => $q->whereNotNull($col)->when($userIds, fn ($w) => $w->whereIn($col, $userIds));
        $calls = $by(Phonecall::whereBetween('started_at', [$from, $to]), 'user_id')->selectRaw('user_id, count(*) n, avg(duration_sec) d')->groupBy('user_id')->get()->keyBy('user_id');
        $msgs = $by(ContactLog::whereBetween('created_at', [$from, $to]), 'user_id')->selectRaw('user_id, channel, count(*) n')->groupBy('user_id', 'channel')->get()->groupBy('user_id');
        $notes = $by(Note::whereBetween('created_at', [$from, $to]), 'user_id')->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');
        $fixed = $by(WorkItem::whereBetween('resolved_at', [$from, $to]), 'resolved_by')->selectRaw('resolved_by, count(*) n')->groupBy('resolved_by')->pluck('n', 'resolved_by');
        $cbs = $by(Callback::whereBetween('done_at', [$from, $to]), 'done_by')->selectRaw('done_by, count(*) n')->groupBy('done_by')->pluck('n', 'done_by');

        $ids = collect([$calls->keys(), $msgs->keys(), $notes->keys(), $fixed->keys(), $cbs->keys()])->flatten()->unique();

        return $ids->mapWithKeys(fn ($id) => [$id => [
            'calls' => (int) ($calls[$id]->n ?? 0),
            'talk' => isset($calls[$id]) ? (int) round($calls[$id]->d) : null,
            'texts' => (int) ($msgs[$id] ?? collect())->where('channel', 'SMS')->sum('n'),
            'emails' => (int) ($msgs[$id] ?? collect())->where('channel', 'Email')->sum('n'),
            'notes' => (int) ($notes[$id] ?? 0),
            'fixed' => (int) ($fixed[$id] ?? 0),
            'callbacks' => (int) ($cbs[$id] ?? 0),
        ]]);
    }

    /** Staff who can open Corral, with their counts (zeros included), busiest first. */
    public static function table(string $period): Collection
    {
        [$from, $to] = self::range($period);
        $counts = self::counts($from, $to);
        $zero = array_fill_keys(array_keys(self::MEASURES), 0) + ['talk' => null];

        return User::with('role')->where('active', true)->orderBy('name')->get()->filter(fn ($u) => $u->hasPerm('corral'))
            ->map(fn ($u) => ['user' => $u] + ($counts[$u->id] ?? $zero))
            ->sortByDesc(fn ($r) => $r['calls'] + $r['texts'] + $r['emails'] + $r['notes'] + $r['fixed'] + $r['callbacks'])->values();
    }

    /** One person, day by day (Central time). */
    public static function days(User $u, string $period): Collection
    {
        [$from, $to] = self::range($period);
        $tz = config('corral.text_hours.timezone');
        $rows = collect();
        for ($d = $from->copy()->setTimezone($tz)->startOfDay(); $d->lte($to->copy()->setTimezone($tz)); $d->addDay()) {
            $c = self::counts($d->copy()->setTimezone('UTC'), $d->copy()->endOfDay()->setTimezone('UTC'), [$u->id])->get($u->id);
            $rows->push(['date' => $d->copy()] + ($c ?? array_fill_keys(array_keys(self::MEASURES), 0) + ['talk' => null]));
        }

        return $rows->reverse()->values();
    }

    public static function talk(?int $sec): string
    {
        return $sec === null ? '—' : intdiv($sec, 60).':'.str_pad((string) ($sec % 60), 2, '0', STR_PAD_LEFT);
    }
}
