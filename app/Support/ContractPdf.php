<?php

namespace App\Support;

use App\Models\PlanTerm;

/**
 * The signed electricity service agreement for one plan term, as a one-page PDF: who, where, the plan and its price,
 * the contract dates, and the electronic signature (name typed, date and time, IP address).
 */
class ContractPdf
{
    private const NAVY = [0.063, 0.133, 0.278];

    private const CYAN = [0, 0.682, 0.937];

    private const GREY = [0.42, 0.45, 0.5];

    private const SKY = [0.93, 0.96, 0.97];

    public static function make(PlanTerm $t): string
    {
        return self::build($t)->output(config('brand.name').' service agreement '.$t->customer->account);
    }

    public static function build(PlanTerm $t): Pdf
    {
        $c = $t->customer;
        $plan = $t->plan;
        $tz = 'America/Chicago';
        $pdf = new Pdf;
        $pdf->rect(0, 0, Pdf::W, 86, self::NAVY)
            ->text(40, 40, strtoupper(config('brand.name')), 20, true, [1, 1, 1])
            ->text(40, 60, 'Electricity Service Agreement', 11, false, [0.75, 0.85, 0.95])
            ->text(572, 40, 'Account '.$c->account, 11, true, [1, 1, 1], 'right')
            ->text(572, 58, 'PUCT Cert. '.config('brand.puct'), 10, false, [0.75, 0.85, 0.95], 'right');

        $y = 120;
        $pdf->text(40, $y, 'CUSTOMER', 10, true, self::CYAN)->line(40, $y + 8, 572, $y + 8, self::NAVY, 1.2);
        $rows = [
            ['Name', $c->name],
            ['Service address', trim($c->address.($c->unit ? ' #'.$c->unit : '').', '.($c->city ? $c->city.', ' : '').'TX '.$c->zip)],
            ['ESIID', $c->esiid ?: 'Not yet known'],
            ['Phone / email', trim(($c->phone ?: '').($c->email ? '  ·  '.$c->email : ''))],
        ];
        $y = self::rows($pdf, $rows, $y + 26);

        $y += 16;
        $pdf->text(40, $y, 'PLAN', 10, true, self::CYAN)->line(40, $y + 8, 572, $y + 8, self::NAVY, 1.2);
        $rows = [
            ['Plan', $plan?->name ?? '—'],
            ['Term', $plan ? ($plan->term === 1 ? 'Month-to-month' : $plan->term.' months, fixed rate') : '—'],
            ['Contract', ($t->contract_start?->format('F j, Y') ?? 'Starts when service starts').' to '.($t->contract_end?->format('F j, Y') ?? ($plan?->term === 1 ? 'no end date' : 'the end of the term'))],
            ['Energy charge', $t->energy_charge ? number_format($t->energy_charge * 100, 4).'¢ per kWh' : 'As on the Electricity Facts Label'],
            ['Average price at 2,000 kWh', $t->rate_2000 ? number_format($t->rate_2000, 1).'¢ per kWh, delivery charges included' : 'As on the Electricity Facts Label'],
            ['Base charge', $plan && $plan->mrc !== null ? '$'.number_format((float) $plan->mrc, 2).' per bill' : '—'],
            ['Early termination fee', $plan?->etf ?: 'None'],
        ];
        $y = self::rows($pdf, $rows, $y + 26);

        $y += 16;
        $pdf->text(40, $y, 'DOCUMENTS', 10, true, self::CYAN)->line(40, $y + 8, 572, $y + 8, self::NAVY, 1.2);
        foreach (['The Electricity Facts Label (EFL), Terms of Service (TOS) and Your Rights as a Customer (YRAC) for this plan are part of this agreement.',
            'Questions: '.config('brand.phone').'. Complaints the company cannot resolve can go to the Public Utility Commission of Texas.'] as $i => $line) {
            $pdf->text(40, $y + 26 + $i * 16, $line, 9, false, self::GREY);
        }
        $y += 72;

        $pdf->rect(40, $y, 532, 92, self::SKY)
            ->text(56, $y + 22, 'SIGNED ELECTRONICALLY', 9, true, self::GREY)
            ->text(56, $y + 50, $t->signed_name ?? 'Not signed', 18, true, self::NAVY)
            ->text(56, $y + 72, $t->signed_at ? $t->signed_at->setTimezone($tz)->format('F j, Y \a\t g:i A').' Central  ·  IP '.$t->signed_ip : 'This agreement has not been signed yet.', 9, false, self::GREY)
            ->text(556, $y + 22, 'Plan term #'.$t->id, 9, false, self::GREY, 'right');

        return $pdf;
    }

    private static function rows(Pdf $pdf, array $rows, float $y): float
    {
        foreach ($rows as $i => [$label, $value]) {
            $pdf->text(40, $y + $i * 18, $label, 10, false, self::GREY)->text(220, $y + $i * 18, (string) $value, 10, true, self::NAVY);
        }

        return $y + count($rows) * 18;
    }
}
