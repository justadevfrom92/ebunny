<?php

namespace App\Support;

use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Support\Carbon;

/**
 * Daily cash for accounting (Caboose → Daily Cash): one day's payments that went through, by payment type and by where
 * they were made; payments that failed; payments reversed that day; refunds paid out that day; and the net.
 * Days are Central time.
 */
class CashReport
{
    public static function day(Carbon $day): array
    {
        $from = $day->copy()->startOfDay();
        $to = $day->copy()->endOfDay();
        $paid = Payment::whereDate('paid_on', $day->toDateString())->where('status', 'Success')->get();
        $failed = Payment::whereDate('paid_on', $day->toDateString())->where('status', 'Failed')->get();
        $reversed = Payment::whereBetween('reversed_at', [$from->copy()->utc(), $to->copy()->utc()])->get();
        $refunds = Refund::where('status', 'paid')->whereBetween('paid_at', [$from->copy()->utc(), $to->copy()->utc()])->get();
        $group = fn ($rows, $key) => $rows->groupBy(fn ($p) => $p->{$key} ?: 'Other')->map(fn ($g) => ['count' => $g->count(), 'total' => round($g->sum('amount'), 2)])->sortKeys()->all();

        return [
            'day' => $day, 'paid' => round($paid->sum('amount'), 2), 'paid_count' => $paid->count(),
            'by_method' => $group($paid, 'method'), 'by_source' => $group($paid, 'source'),
            'failed' => round($failed->sum('amount'), 2), 'failed_count' => $failed->count(),
            'reversed' => round($reversed->sum('amount'), 2), 'reversed_count' => $reversed->count(),
            'refunds' => round($refunds->sum('amount'), 2), 'refund_count' => $refunds->count(), 'refunds_by_method' => $group($refunds, 'method'),
            'net' => round($paid->sum('amount') - $reversed->sum('amount') - $refunds->sum('amount'), 2),
        ];
    }

    /** The report as plain text, for the morning email */
    public static function text(array $r): string
    {
        $m = fn ($v) => '$'.number_format($v, 2);
        $lines = ['Daily cash for '.$r['day']->format('l, F j, Y'), '', 'Payments in: '.$m($r['paid']).' ('.$r['paid_count'].')'];
        foreach ($r['by_method'] as $k => $v) {
            $lines[] = '  '.$k.': '.$m($v['total']).' ('.$v['count'].')';
        }
        $lines[] = 'Reversed: '.$m($r['reversed']).' ('.$r['reversed_count'].')';
        $lines[] = 'Refunds paid: '.$m($r['refunds']).' ('.$r['refund_count'].')';
        $lines[] = 'Net: '.$m($r['net']);
        $lines[] = 'Failed (not collected): '.$m($r['failed']).' ('.$r['failed_count'].')';

        return implode("\n", $lines);
    }
}
