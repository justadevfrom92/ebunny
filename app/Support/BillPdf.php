<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\BillMessage;

/**
 * A customer's bill as a one-page PDF statement: account and service address, amount due,
 * charges (energy, delivery, taxes and fees), payments since the last bill and 12 months of usage.
 * Charges are the bill's own lines (BillCharges): energy, base, delivery, credits and fees, taxes.
 */
class BillPdf
{
    private const NAVY = [0.063, 0.133, 0.278];

    private const CYAN = [0, 0.682, 0.937];

    private const GREY = [0.42, 0.45, 0.5];

    private const SKY = [0.93, 0.96, 0.97];

    /** Spanish bill wording */
    public const ES = [
        'Electricity Bill' => 'Factura de electricidad', 'Invoice' => 'Factura', 'Bill date' => 'Fecha de factura', 'Account' => 'Cuenta', 'Plan' => 'Plan',
        'AMOUNT DUE' => 'MONTO A PAGAR', 'Due' => 'Vence el', 'Due on receipt' => 'Vence al recibirla', 'Paid' => 'Pagada el', 'thank you' => 'gracias',
        'Pay in My Account, by phone or AutoPay' => 'Pague en Mi Cuenta, por teléfono o con AutoPay',
        'ACCOUNT SUMMARY' => 'RESUMEN DE CUENTA', 'Previous bill' => 'Factura anterior', 'Payments received - thank you' => 'Pagos recibidos - gracias',
        'Credit carried forward' => 'Crédito a favor', 'Balance forward' => 'Saldo anterior', 'New charges this period' => 'Cargos nuevos de este periodo', 'Amount due' => 'Monto a pagar',
        'CHARGES FOR' => 'CARGOS DEL', 'Set by your utility and passed through' => 'Fijado por su compañía de distribución y cobrado sin cambios', 'Taxes and fees' => 'Impuestos y cargos',
        'Total new charges' => 'Total de cargos nuevos', 'Average price this period' => 'Precio promedio de este periodo', 'per kWh' => 'por kWh', 'YOUR USAGE (kWh)' => 'SU CONSUMO (kWh)',
        'Questions? Call' => '¿Preguntas? Llame al', 'or chat in My Account.' => 'o escríbanos en Mi Cuenta.',
        'Outages and emergencies: call your utility' => 'Apagones y emergencias: llame a su compañía de distribución',
        'Energy charge' => 'Cargo por energía', 'Energy' => 'Energía', 'Base charge' => 'Cargo base', 'Base fee' => 'Cargo base', 'Delivery charge' => 'Cargo de distribución',
        'Delivery charges' => 'Cargos de distribución', 'Utility delivery (per kWh)' => 'Distribución (por kWh)', 'Utility delivery (monthly)' => 'Distribución (mensual)',
        'Usage credit' => 'Crédito por consumo', 'Late fee' => 'Cargo por pago tardío', 'Low-income discount' => 'Descuento para bajos ingresos',
        'Other charges and adjustments' => 'Otros cargos y ajustes', 'Gross receipts tax reimbursement' => 'Reembolso del impuesto sobre ingresos brutos',
        'PUC assessment' => 'Cargo de la PUC', 'Miscellaneous gross receipts tax' => 'Impuesto misceláneo sobre ingresos brutos',
    ];

    /** Line labels that end in a detail, e.g. "Delivery charge (Oncor)"; longest first */
    private const ES_START = ['Delivery charge, monthly' => 'Cargo de distribución, mensual', 'Delivery charge' => 'Cargo de distribución', 'Sales tax' => 'Impuesto sobre ventas'];

    public static function make(Bill $b): string
    {
        return self::build($b)->output(config('brand.name').' bill '.($b->invoice ?: $b->reference));
    }

    /** The drawn page, before it's written out as a PDF (or shown as SVG). */
    public static function build(Bill $b): Pdf
    {
        $c = $b->customer;
        $pdf = new Pdf;
        $money = fn ($v) => '$'.number_format((float) $v, 2);
        // Spanish customers (customers.language) get the bill in Spanish
        $es = $c->language === 'Spanish';
        $t = fn (string $en) => ! $es ? $en : (self::ES[$en] ?? collect(self::ES_START)->reduce(fn ($out, $esp, $start) => $out === $en && str_starts_with($en, $start) ? $esp.substr($en, strlen($start)) : $out, $en));
        $date = fn ($d, string $fmt) => $es ? $d->copy()->locale('es')->translatedFormat($fmt === 'F j, Y' ? 'j \\d\\e F \\d\\e Y' : ($fmt === 'M j, Y' ? 'j M Y' : ($fmt === 'M j' ? 'j M' : $fmt))) : $d->format($fmt);
        $amount = (float) $b->amount;
        $prev = $c->bills()->where('billed_on', '<', $b->billed_on)->orderByDesc('billed_on')->first();
        $paid = $prev ? (float) $c->payments()->whereBetween('paid_on', [$prev->billed_on, $b->billed_on])->where('status', '!=', 'Failed')->sum('amount') : 0;
        // Balance carried from the last bill (a credit when more was paid), then this bill's charges
        $forward = round(($prev ? (float) $prev->amount : 0) - $paid, 2);
        $due = max(0, round($forward + $amount, 2));

        // Header band
        $pdf->rect(0, 0, Pdf::W, 86, self::NAVY)
            ->text(40, 40, strtoupper(config('brand.name')), 20, true, [1, 1, 1])
            ->text(40, 60, $t('Electricity Bill'), 11, false, [0.75, 0.85, 0.95])
            ->text(572, 40, $t('Invoice').' '.($b->invoice ?: $b->reference), 11, true, [1, 1, 1], 'right')
            ->text(572, 58, $t('Bill date').' '.$date($b->billed_on, 'F j, Y'), 10, false, [0.75, 0.85, 0.95], 'right');

        // Customer and account
        $y = 118;
        $pdf->text(40, $y, $c->name, 12, true)
            ->text(40, $y + 16, trim($c->address.($c->unit ? ' #'.$c->unit : '')), 10, false, self::GREY)
            ->text(40, $y + 30, trim(($c->city ? $c->city.', ' : '').'TX '.$c->zip), 10, false, self::GREY)
            ->text(40, $y + 50, $t('Account').' '.$c->account, 10, true)
            ->text(40, $y + 64, 'ESIID '.($c->esiid ?: '—'), 9, false, self::GREY)
            ->text(40, $y + 78, $t('Plan').': '.($c->plan?->name ?? '—'), 9, false, self::GREY);

        // Amount due box
        $pdf->rect(340, $y - 16, 232, 106, self::SKY)
            ->text(356, $y + 4, $t('AMOUNT DUE'), 9, true, self::GREY)
            ->text(356, $y + 36, $money($due), 28, true)
            ->text(356, $y + 58, ($b->due_on ? $t('Due').' '.$date($b->due_on, 'F j, Y') : $t('Due on receipt')), 11, true, self::CYAN)
            ->text(356, $y + 76, $b->paid_on ? $t('Paid').' '.$date($b->paid_on, 'M j, Y').' - '.$t('thank you') : $t('Pay in My Account, by phone or AutoPay'), 9, false, self::GREY);

        // Summary
        $y = 250;
        $pdf->text(40, $y, $t('ACCOUNT SUMMARY'), 10, true, self::CYAN)->line(40, $y + 8, 572, $y + 8, self::NAVY, 1.2);
        $rows = [[$t('Previous bill'), $prev ? $money($prev->amount) : '$0.00'], [$t('Payments received - thank you'), $paid ? '-'.$money($paid) : '$0.00'],
            [$forward < 0 ? $t('Credit carried forward') : $t('Balance forward'), ($forward < 0 ? '-' : '').$money(abs($forward))], [$t('New charges this period'), $money($amount)]];
        foreach ($rows as $i => [$label, $v]) {
            $ry = $y + 26 + $i * 18;
            $pdf->text(40, $ry, $label, 10)->text(572, $ry, $v, 10, false, self::NAVY, 'right');
        }
        $pdf->line(40, $y + 94, 572, $y + 94)->text(40, $y + 110, $t('Amount due'), 11, true)->text(572, $y + 110, $money($due), 11, true, self::NAVY, 'right');

        // Charges
        $y = 386;
        $period = ($b->period_start ? $date($b->period_start, 'M j') : '').' - '.($b->period_end ? $date($b->period_end, 'M j, Y') : '');
        $pdf->text(40, $y, $t('CHARGES FOR').' '.mb_strtoupper($period), 10, true, self::CYAN)->line(40, $y + 8, 572, $y + 8, self::NAVY, 1.2);
        $kwh = max(1, (int) $b->kwh);
        // This bill's own charges (BillCharges), taxes on one line
        $lines = BillCharges::lines($b);
        $taxes = $lines->where('kind', 'tax');
        $rows = $lines->where('kind', '!=', 'tax')->map(fn ($l) => [$t($l['label']), match (true) {
            $l['quantity'] !== null && $l['rate'] !== null => number_format($l['quantity']).' kWh x '.rtrim(rtrim(number_format($l['rate'] * 100, 4), '0'), '.').'¢',
            in_array($l['kind'], ['delivery_kwh', 'delivery_fixed'], true) => $t('Set by your utility and passed through'),
            default => '',
        }, $l['amount']])->values();
        if ($taxes->isNotEmpty()) {
            $rows->push([$t('Taxes and fees'), $taxes->pluck('label')->map($t)->implode(', '), round($taxes->sum('amount'), 2)]);
        }
        foreach ($rows->take(8) as $i => [$label, $note, $v]) {
            $ry = $y + 26 + $i * 13.5;
            $pdf->text(40, $ry, $label, 9.5, true)->text(250, $ry, $note, 8.5, false, self::GREY)->text(572, $ry, ($v < 0 ? '-' : '').$money(abs($v)), 9.5, false, self::NAVY, 'right');
        }
        $ty = $y + 26 + min(8, $rows->count()) * 13.5;
        $pdf->line(40, $ty - 6, 572, $ty - 6)->text(40, $ty + 8, $t('Total new charges'), 11, true)->text(572, $ty + 8, $money($amount), 11, true, self::NAVY, 'right')
            ->text(40, $ty + 24, $t('Average price this period').': '.number_format($amount / $kwh * 100, 1).'¢ '.$t('per kWh'), 9, false, self::GREY);

        // Usage history
        $y = 556;
        $pdf->text(40, $y, $t('YOUR USAGE (kWh)'), 10, true, self::CYAN)->line(40, $y + 8, 572, $y + 8, self::NAVY, 1.2);
        $hist = $c->bills()->where('billed_on', '<=', $b->billed_on)->orderByDesc('billed_on')->limit(12)->get()->reverse()->values();
        $max = max(1, (int) $hist->max('kwh'));
        $slot = 532 / 12;
        foreach ($hist as $i => $h) {
            $bh = round($h->kwh / $max * 90, 1);
            $x = 40 + $i * $slot + 6;
            $pdf->rect($x, $y + 116 - $bh, $slot - 12, $bh, $h->is($b) ? self::CYAN : [0.75, 0.82, 0.9])
                ->text($x + ($slot - 12) / 2, $y + 112 - $bh, number_format($h->kwh), 7, $h->is($b), self::NAVY, 'center')
                ->text($x + ($slot - 12) / 2, $y + 130, $date($h->billed_on, 'M'), 7.5, false, self::GREY, 'center');
        }

        // Bill message (Rodeo → Bill Messages) for this bill date, ZIP and plan
        if ($msg = BillMessage::forBill($b)) {
            $pdf->rect(40, 692, 532, 16, self::SKY)->text(48, 703, $msg->body, 8.5, true, self::NAVY);
        }

        // Footer
        $pdf->line(40, 712, 572, 712)
            ->text(40, 730, $t('Questions? Call').' '.config('brand.phone').' '.$t('or chat in My Account.'), 9, true)
            ->text(40, 744, $t('Outages and emergencies: call your utility').' ('.($c->market?->short ?? 'TDSP').').', 8.5, false, self::GREY)
            ->text(40, 758, config('brand.name').' · PUCT Cert. No. '.config('brand.puct'), 8.5, false, self::GREY);

        return $pdf;
    }
}
