<?php

namespace App\Support;

use App\Models\CallReview;
use App\Models\Customer;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Phonecall;
use App\Models\Refund;
use App\Models\SupportTicket;
use Illuminate\Support\Carbon;

/** The week's numbers for Leads (Corral → Weekly KPIs, and the Monday email): Monday – Sunday. */
class WeeklyKpis
{
    /** key => [label, format: n | money | pct | hours | min, lower is better?] */
    public const MEASURES = [
        'calls' => ['Phone calls', 'n', false],
        'call_min' => ['Average call length', 'min', true],
        'tickets_in' => ['Tickets opened', 'n', null],
        'tickets_solved' => ['Tickets solved', 'n', false],
        'first_reply' => ['Average first reply', 'hours', true],
        'approval' => ['Ticket approval', 'pct', false],
        'call_quality' => ['Call review average', 'pct', false],
        'payments' => ['Payments received', 'money', false],
        'credits' => ['Credits approved', 'money', true],
        'refunds' => ['Refunds paid', 'money', null],
        'new_accounts' => ['New accounts', 'n', false],
        'closed_accounts' => ['Accounts closed', 'n', true],
    ];

    public static function week(Carbon $start): array
    {
        $s = $start->copy()->startOfWeek();
        $e = $s->copy()->endOfWeek();
        $b = [$s, $e];
        $calls = Phonecall::whereBetween('started_at', $b);
        $replied = SupportTicket::whereBetween('created_at', $b)->whereNotNull('first_response_at')->get(['created_at', 'first_response_at']);

        return [
            'calls' => (clone $calls)->count(),
            'call_min' => round((float) (clone $calls)->avg('duration_sec') / 60, 1),
            'tickets_in' => SupportTicket::whereBetween('created_at', $b)->count(),
            'tickets_solved' => SupportTicket::whereBetween('solved_at', $b)->count(),
            'first_reply' => $replied->isEmpty() ? null : round($replied->avg(fn ($t) => $t->created_at->diffInMinutes($t->first_response_at)) / 60, 1),
            'approval' => SupportTicket::approval(SupportTicket::whereBetween('rated_at', $b))['pct'],
            'call_quality' => ($q = CallReview::whereBetween('created_at', $b)->avg('percent')) === null ? null : round((float) $q, 1),
            'payments' => round((float) Payment::where('status', 'Success')->whereBetween('paid_on', [$s->toDateString(), $e->toDateString()])->sum('amount'), 2),
            'credits' => round((float) LedgerEntry::where('kind', 'credit')->where('status', 'applied')->whereBetween('decided_at', $b)->sum('amount'), 2),
            'refunds' => round((float) Refund::whereBetween('paid_at', $b)->sum('amount'), 2),
            'new_accounts' => Customer::whereBetween('created_at', $b)->count(),
            'closed_accounts' => Customer::whereBetween('closed_on', [$s->toDateString(), $e->toDateString()])->count(),
        ];
    }

    public static function format(string $key, $v): string
    {
        if ($v === null) {
            return '—';
        }

        return match (self::MEASURES[$key][1]) {
            'money' => '$'.number_format($v, 2),
            'pct' => rtrim(rtrim(number_format($v, 1), '0'), '.').'%',
            'hours' => rtrim(rtrim(number_format($v, 1), '0'), '.').' hrs',
            'min' => rtrim(rtrim(number_format($v, 1), '0'), '.').' min',
            default => number_format($v),
        };
    }

    /** "↑ 12%" against the week before, and whether that's good (null = neither) */
    public static function change(string $key, $now, $before): array
    {
        if ($now === null || $before === null || (float) $before == 0.0) {
            return ['', null];
        }
        $pct = round(($now - $before) / abs($before) * 100);
        $lowerBetter = self::MEASURES[$key][2];

        return [($pct > 0 ? '↑ ' : ($pct < 0 ? '↓ ' : '')).abs($pct).'%', $pct === 0.0 || $lowerBetter === null ? null : (($pct < 0) === $lowerBetter)];
    }

    /** The email text */
    public static function email(Carbon $start): string
    {
        $now = self::week($start);
        $before = self::week($start->copy()->subWeek());
        $lines = ['Week of '.$start->copy()->startOfWeek()->format('F j').' – '.$start->copy()->endOfWeek()->format('F j, Y'), ''];
        foreach (self::MEASURES as $k => [$label]) {
            $lines[] = str_pad($label.':', 26).self::format($k, $now[$k]).(($c = self::change($k, $now[$k], $before[$k])[0]) ? '  ('.$c.' vs the week before)' : '');
        }
        $lines[] = '';
        $lines[] = 'Details: '.route('corral.kpis');

        return implode("\n", $lines);
    }
}
