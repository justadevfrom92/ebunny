<?php

namespace App\Support;

use App\Models\ShopOrder;

/** Invoice for a Shop order (My Account → Orders, and Corral's order page): items, bundle savings, tax, how it was paid, ship-to. */
class ShopInvoicePdf
{
    private const NAVY = [0.063, 0.133, 0.278];

    private const CYAN = [0, 0.682, 0.937];

    private const GREY = [0.42, 0.45, 0.5];

    private const SKY = [0.93, 0.96, 0.97];

    public static function make(ShopOrder $o): string
    {
        $o->loadMissing(['customer', 'method']);
        $c = $o->customer;
        $money = fn ($v) => '$'.number_format((float) $v, 2);
        $pdf = new Pdf;
        $pdf->rect(0, 0, Pdf::W, 70, self::NAVY)
            ->text(40, 34, strtoupper(config('brand.name')), 18, true, [1, 1, 1])
            ->text(40, 54, 'Shop Order Invoice', 11, false, [0.75, 0.85, 0.95])
            ->text(572, 34, 'Order '.$o->number, 11, true, [1, 1, 1], 'right')
            ->text(572, 54, 'Placed '.$o->created_at->format('F j, Y'), 10, false, [0.75, 0.85, 0.95], 'right');

        $y = 104;
        $ship = $o->ship_to ?? [];
        $pdf->text(40, $y, 'Bill to', 9, true, self::GREY)->text(320, $y, 'Ship to', 9, true, self::GREY)
            ->text(40, $y + 16, $c?->name ?? '', 11, true)->text(320, $y + 16, $ship['name'] ?? ($c?->name ?? ''), 11, true)
            ->text(40, $y + 30, 'Account '.($c?->account ?? ''), 10, false, self::GREY)->text(320, $y + 30, $ship['street'] ?? '', 10, false, self::GREY)
            ->text(320, $y + 44, trim(($ship['city'] ?? '').', '.($ship['state'] ?? 'TX').' '.($ship['zip'] ?? ''), ', '), 10, false, self::GREY);

        $y += 76;
        $pdf->text(40, $y, 'Items', 10, true, self::CYAN)->line(40, $y + 8, 572, $y + 8, self::NAVY, 1.2);
        $y += 24;
        $pdf->text(40, $y, 'Item', 9.5, true, self::GREY)->text(330, $y, 'Qty', 9.5, true, self::GREY, 'right')->text(450, $y, 'Price', 9.5, true, self::GREY, 'right')->text(572, $y, 'Total', 9.5, true, self::GREY, 'right');
        foreach ($o->items as $i) {
            $y += 18;
            $monthly = ! empty($i['monthly']);
            $pdf->text(40, $y, mb_strimwidth($i['name'].' ('.$i['sku'].')', 0, 58, '…'), 9.5)->text(330, $y, (string) $i['qty'], 9.5, false, self::NAVY, 'right')
                ->text(450, $y, $monthly ? $money($i['line']).'/mo' : $money($i['price']), 9.5, false, self::NAVY, 'right')
                ->text(572, $y, $monthly ? $money($i['line']).'/mo' : $money($i['line']), 9.5, false, self::NAVY, 'right');
        }

        $y += 30;
        $lines = [['Items', $money($o->subtotal)]];
        foreach ($o->bundles ?? [] as $b) {
            $lines[] = ['Bundle: '.$b['name'].($b['times'] > 1 ? ' ×'.$b['times'] : ''), '−'.$money($b['savings'])];
        }
        if ($o->promo_code) {
            $lines[] = ['Promo code '.$o->promo_code, '−'.$money($o->promo_discount)];
        }
        $lines[] = ['Shipping', $o->shipping > 0 ? $money($o->shipping) : 'Free'];
        $lines[] = ['Sales tax', $money($o->tax)];
        foreach ($lines as [$k, $v]) {
            $pdf->text(440, $y, $k, 10, false, self::GREY, 'right')->text(572, $y, $v, 10, false, self::NAVY, 'right');
            $y += 16;
        }
        $pdf->rect(300, $y - 4, 272, 26, self::SKY)->text(440, $y + 13, 'Total', 11, true, self::NAVY, 'right')->text(572, $y + 13, $money($o->total), 11, true, self::NAVY, 'right');
        $y += 40;
        if ($o->monthly > 0) {
            $pdf->text(572, $y, 'Protection plans: '.$money($o->monthly).'/mo added to your electricity bill', 9.5, false, self::GREY, 'right');
            $y += 16;
        }
        $paid = $o->pay_with === 'bill' ? 'Added to the electricity bill' : ($o->method ? $o->method->label() : 'Card');
        $pdf->text(40, $y + 10, 'Paid with: '.$paid.' · Payment: '.$o->payment_status.' · Status: '.$o->status, 10, false, self::GREY);
        if ($o->stars > 0) {
            $pdf->text(40, $y + 26, 'Rewards stars earned: '.number_format($o->stars), 10, false, self::GREY);
        }
        $pdf->text(40, 760, 'Questions? Call '.config('brand.phone').'. Items can be returned within 30 days.', 9, false, self::GREY);

        return $pdf->output(config('brand.name').' invoice '.$o->number);
    }
}
