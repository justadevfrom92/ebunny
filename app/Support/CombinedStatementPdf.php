<?php

namespace App\Support;

use App\Models\Customer;

/**
 * Combined statement for a customer with more than one property (linked accounts): each property's latest bill,
 * due date and balance on one page, with the total owed. Each property still gets its own bill.
 */
class CombinedStatementPdf
{
    private const NAVY = [0.063, 0.133, 0.278];

    private const CYAN = [0, 0.682, 0.937];

    private const GREY = [0.42, 0.45, 0.5];

    private const SKY = [0.93, 0.96, 0.97];

    public static function make(Customer $c): string
    {
        return self::build($c)->output(config('brand.name').' combined statement '.$c->account);
    }

    public static function build(Customer $c): Pdf
    {
        $props = $c->properties();
        $money = fn ($v) => '$'.number_format((float) $v, 2);
        $pdf = new Pdf;
        $header = function (Pdf $pdf) use ($c) {
            $pdf->rect(0, 0, Pdf::W, 70, self::NAVY)
                ->text(40, 34, strtoupper(config('brand.name')), 18, true, [1, 1, 1])
                ->text(40, 54, 'Combined Statement', 11, false, [0.75, 0.85, 0.95])
                ->text(572, 34, $c->name, 11, true, [1, 1, 1], 'right')
                ->text(572, 52, 'As of '.today()->format('F j, Y'), 10, false, [0.75, 0.85, 0.95], 'right');
        };
        $header($pdf);
        $total = $props->sum(fn ($p) => max(0, (float) $p->balance));
        $pdf->rect(40, 90, 532, 60, self::SKY)
            ->text(56, 112, 'TOTAL OWED ON '.$props->count().' PROPERTIES', 9, true, self::GREY)
            ->text(56, 138, $money($total), 22, true)
            ->text(556, 112, 'Each property has its own bill and due date.', 9, false, self::GREY, 'right')
            ->text(556, 130, 'Pay them all at once in My Account.', 9, false, self::GREY, 'right');

        $cols = [40 => 'Property', 250 => 'Account', 330 => 'Last Bill', 418 => 'Amount', 480 => 'Due', 572 => 'Balance'];
        $y = 180;
        $head = function (Pdf $pdf, float $y) use ($cols) {
            foreach ($cols as $x => $l) {
                $pdf->text($x, $y, strtoupper($l), 8.5, true, self::CYAN, $x === 572 ? 'right' : 'left');
            }
            $pdf->line(40, $y + 7, 572, $y + 7, self::NAVY, 1.1);
        };
        $head($pdf, $y);
        $y += 24;
        foreach ($props as $p) {
            if ($y > 730) {
                $pdf->newPage();
                $header($pdf);
                $head($pdf, $y = 100);
                $y += 24;
            }
            $b = $p->bills()->orderByDesc('billed_on')->first();
            $label = $p->propertyLabel();
            while ($pdf->measure($label, 9.5) > 200 && mb_strlen($label) > 4) {
                $label = mb_substr($label, 0, -2);
            }
            $pdf->text(40, $y, $label === $p->propertyLabel() ? $label : $label.'…', 9.5, true)
                ->text(250, $y, $p->account, 9.5)
                ->text(330, $y, $b ? $b->billed_on->format('n/j/Y') : '—', 9.5)
                ->text(418, $y, $b ? $money($b->amount) : '—', 9.5)
                ->text(480, $y, $b?->due_on ? $b->due_on->format('n/j/Y') : '—', 9.5)
                ->text(572, $y, ((float) $p->balance < 0 ? '-' : '').$money(abs((float) $p->balance)).((float) $p->balance < 0 ? ' credit' : ''), 9.5, true, self::NAVY, 'right')
                ->line(40, $y + 8, 572, $y + 8);
            $y += 22;
        }
        $pdf->text(40, $y + 6, 'Total owed', 11, true)->text(572, $y + 6, $money($total), 11, true, self::NAVY, 'right');
        $pdf->line(40, 740, 572, 740)->text(40, 756, 'Questions? Call '.config('brand.phone').' or chat in My Account.', 9, true);

        return $pdf;
    }
}
