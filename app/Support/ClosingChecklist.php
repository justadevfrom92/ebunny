<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\MeterRead;
use App\Models\Refund;

/**
 * What's left to do after an account closes (its status became dropped, moved out, cancelled or disconnected):
 * final read, final bill, deposit, balance, goodbye email, plus hand-checked items (config corral.closing_manual).
 * Any item can be marked done by hand; the automatic ones also tick themselves.
 */
class ClosingChecklist
{
    public const ITEMS = [
        'final_read' => 'Final meter read received',
        'final_bill' => 'Final bill sent',
        'deposit' => 'Deposit applied or refunded',
        'balance' => 'Balance settled',
        'goodbye' => 'Goodbye email sent',
    ];

    /** @return array<string, array{label: string, done: bool, how: string, auto: bool}> */
    public static function check(Customer $c): array
    {
        $from = $c->closed_on ?? today();
        $read = MeterRead::where('customer_id', $c->id)->where('read_on', '>=', $from)->orderByDesc('read_on')->first();
        $bill = Bill::where('customer_id', $c->id)->where('billed_on', '>=', $from)->orderByDesc('billed_on')->first();
        $refund = Refund::where('customer_id', $c->id)->where('created_at', '>=', $from)->whereIn('status', ['requested', 'approved', 'paid'])->latest('id')->first();
        $bye = $c->contactLogs()->whereIn('template', ['Survey - Farewell', 'Review Request'])->where('sent_at', '>=', $from)->latest('sent_at')->first();
        $bal = round((float) $c->balance, 2);

        $auto = [
            'final_read' => [(bool) $read, $read ? number_format((float) $read->kwh).' kWh on '.$read->read_on->format('n/j/Y') : 'No read since it closed'],
            'final_bill' => [(bool) $bill, $bill ? '$'.number_format((float) $bill->amount, 2).' on '.$bill->billed_on->format('n/j/Y') : 'No bill since it closed'],
            'deposit' => [(float) $c->deposit_held <= 0, (float) $c->deposit_held > 0 ? '$'.number_format((float) $c->deposit_held, 2).' still held' : 'No deposit held'],
            'balance' => match (true) {
                abs($bal) < 0.01 => [true, 'Nothing owed'],
                (bool) $c->written_off_at => [true, 'Written off '.$c->written_off_at->format('n/j/Y')],
                (bool) $c->collections_at => [true, 'In collections since '.$c->collections_at->format('n/j/Y')],
                $bal < 0 && $refund => [true, 'Refund #'.$refund->id.' '.$refund->status],
                default => [false, $bal > 0 ? '$'.number_format($bal, 2).' owed' : '$'.number_format(-$bal, 2).' credit to refund'],
            },
            'goodbye' => [(bool) $bye, $bye ? $bye->template.' '.$bye->sent_at->format('n/j/Y') : ($c->email ? 'Not sent yet' : 'No email on file')],
        ];
        $marks = $c->closing_checks ?? [];
        $out = [];
        foreach (self::ITEMS + config('corral.closing_manual') as $key => $label) {
            $mark = $marks[$key] ?? null;
            [$done, $how] = $auto[$key] ?? [false, 'Check by hand'];
            $out[$key] = ['label' => $label, 'auto' => isset($auto[$key]),
                'done' => $done || (bool) $mark, 'how' => ! $done && $mark ? 'Marked done by '.$mark['by'].' on '.date('n/j/Y', strtotime($mark['at'])) : $how];
        }

        return $out;
    }

    /** [done, total] */
    public static function progress(Customer $c): array
    {
        $items = self::check($c);

        return [collect($items)->where('done', true)->count(), count($items)];
    }
}
