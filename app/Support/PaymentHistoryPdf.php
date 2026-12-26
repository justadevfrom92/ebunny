<?php

namespace App\Support;

use App\Models\Customer;

/**
 * Payment history letter (My Account → View Bills): every payment in the last 12 months (or 24), with bills and whether
 * each was paid by its due date, for a landlord, lender or utility asking for proof of on-time payments.
 */
class PaymentHistoryPdf
{
    private const NAVY = [0.063, 0.133, 0.278];

    private const CYAN = [0, 0.682, 0.937];

    private const GREY = [0.42, 0.45, 0.5];

    private const SKY = [0.93, 0.96, 0.97];

    public static function make(Customer $c, int $months = 12): string
    {
        return self::build($c, $months)->output(config('brand.name').' payment history '.$c->account);
    }

    public static function build(Customer $c, int $months = 12): Pdf
    {
        $from = today()->subMonths($months)->startOfMonth();
        $payments = $c->payments()->where('paid_on', '>=', $from)->whereNull('reversed_at')->where('status', '!=', 'Failed')->orderBy('paid_on')->get();
        $bills = $c->bills()->where('billed_on', '>=', $from)->whereNotNull('due_on')->orderBy('billed_on')->get();
        $due = $bills->filter(fn ($b) => $b->due_on->lte(today()));
        $onTime = $due->filter(fn ($b) => $b->paid_on && $b->paid_on->lte($b->due_on))->count();
        $money = fn ($v) => '$'.number_format((float) $v, 2);

        $pdf = new Pdf;
        $header = function (Pdf $pdf, bool $first) use ($c) {
            $pdf->rect(0, 0, Pdf::W, 70, self::NAVY)
                ->text(40, 34, strtoupper(config('brand.name')), 18, true, [1, 1, 1])
                ->text(40, 54, 'Payment History', 11, false, [0.75, 0.85, 0.95])
                ->text(572, 34, 'Account '.$c->account, 11, true, [1, 1, 1], 'right')
                ->text(572, 54, 'Printed '.today()->format('F j, Y'), 10, false, [0.75, 0.85, 0.95], 'right');
        };
        $header($pdf, true);

        $y = 104;
        $pdf->text(40, $y, $c->name, 12, true)
            ->text(40, $y + 16, trim($c->address.($c->unit ? ' #'.$c->unit : '')).', '.trim(($c->city ? $c->city.', ' : '').'TX '.$c->zip), 10, false, self::GREY)
            ->text(40, $y + 30, 'Customer since '.$c->created_at->format('F Y').' · Status: '.$c->status, 10, false, self::GREY);
        $pdf->rect(40, $y + 46, 532, 54, self::SKY)
            ->text(56, $y + 68, $due->count() ? $onTime.' of '.$due->count().' bills paid by the due date' : 'No bills due in this period', 13, true)
            ->text(56, $y + 86, $payments->count().' payments totaling '.$money($payments->sum('amount')).' from '.$from->format('F j, Y').' to '.today()->format('F j, Y'), 10, false, self::GREY);

        $y += 128;
        $row = function (Pdf $pdf, float $y, array $cols, bool $bold = false, array $rgb = self::NAVY) {
            $pdf->text(40, $y, $cols[0], 9.5, $bold, $rgb)->text(150, $y, $cols[1], 9.5, $bold, $rgb)->text(300, $y, $cols[2], 9.5, $bold, $rgb)
                ->text(440, $y, $cols[3], 9.5, $bold, $rgb)->text(572, $y, $cols[4], 9.5, $bold, $rgb, 'right');
        };
        $section = function (Pdf $pdf, float $y, string $title, array $head) use ($row) {
            $pdf->text(40, $y, $title, 10, true, self::CYAN)->line(40, $y + 8, 572, $y + 8, self::NAVY, 1.2);
            $row($pdf, $y + 24, $head, true, self::GREY);

            return $y + 40;
        };
        $y = $section($pdf, $y, 'BILLS', ['Bill date', 'Amount', 'Due', 'Paid', 'On time?']);
        foreach ($bills as $b) {
            if ($y > 740) {
                $pdf->newPage();
                $header($pdf, false);
                $y = $section($pdf, 100, 'BILLS (CONTINUED)', ['Bill date', 'Amount', 'Due', 'Paid', 'On time?']);
            }
            $ok = $b->paid_on && $b->paid_on->lte($b->due_on);
            $row($pdf, $y, [$b->billed_on->format('n/j/Y'), $money($b->amount), $b->due_on->format('n/j/Y'), $b->paid_on?->format('n/j/Y') ?? ($b->due_on->isFuture() ? 'Not due yet' : 'Not paid'),
                $b->due_on->isFuture() && ! $b->paid_on ? '—' : ($ok ? 'Yes' : 'No')]);
            $y += 16;
        }
        $y += 14;
        if ($y > 700) {
            $pdf->newPage();
            $header($pdf, false);
            $y = 100;
        }
        $y = $section($pdf, $y, 'PAYMENTS', ['Date', 'Amount', 'Method', 'Status', 'Confirmation']);
        foreach ($payments as $p) {
            if ($y > 740) {
                $pdf->newPage();
                $header($pdf, false);
                $y = $section($pdf, 100, 'PAYMENTS (CONTINUED)', ['Date', 'Amount', 'Method', 'Status', 'Confirmation']);
            }
            $row($pdf, $y, [$p->paid_on->format('n/j/Y'), $money($p->amount), (string) $p->method, (string) $p->status, (string) ($p->confirmation ?? $p->reference)]);
            $y += 16;
        }
        if ($payments->isEmpty()) {
            $pdf->text(40, $y, 'No payments in this period.', 9.5, false, self::GREY);
        }
        $pages = $pdf->pageCount();
        for ($i = 0; $i < $pages; $i++) {
            $pdf->onPage($i)->text(40, 770, 'Questions about this history? Call '.config('brand.phone').'.', 8.5, false, self::GREY)
                ->text(572, 770, 'Page '.($i + 1).' of '.$pages, 8.5, false, self::GREY, 'right');
        }

        return $pdf;
    }
}
