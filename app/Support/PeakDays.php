<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\PeakDay;
use App\Services\AccountActions;

/** Sending a peak day alert: a text (email when they can't get texts), in the customer's language, inside their text window. */
class PeakDays
{
    public static function message(Customer $c, PeakDay $d): string
    {
        $perks = $c->products->whereIn('product', ['Peak Perks', 'Peak Perks+'])->isNotEmpty();

        return CustomerText::get($c, 'peak_day', ['date' => $d->day->format('l n/j'), 'from' => TextHours::hourLabel($d->start_hour), 'until' => TextHours::hourLabel($d->end_hour),
            'extra' => ($perks ? CustomerText::get($c, 'peak_day_perks') : '').($d->note ? ' '.$d->note : '')]);
    }

    /** Send to everyone it reaches; returns how many customers. */
    public static function send(PeakDay $d): int
    {
        $n = 0;
        $d->recipients()->with('products')->chunkById(200, function ($customers) use ($d, &$n) {
            foreach ($customers as $c) {
                $text = self::message($c, $d);
                $a = new AccountActions($c, null, 'System');
                if (CustomerReminders::textable($c)) {
                    $a->alert('SMS', 'Peak day alert', $text);
                } elseif ($c->email) {
                    $a->alert('Email', 'Peak day alert', $text);
                } else {
                    continue;
                }
                $n++;
            }
        });
        $d->update(['sent_at' => now(), 'sent_count' => $n]);

        return $n;
    }
}
