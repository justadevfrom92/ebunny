<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Carbon;

/**
 * Texts to customers only go out between 9 AM and 8 PM their time (config corral.text_hours). Outside those hours a
 * text is held and sent at their next 9 AM (et:release-texts). Most of Texas is Central time; El Paso and Hudspeth
 * County (ZIPs 798xx, 799xx, 885xx) are Mountain.
 */
class TextHours
{
    public static function timezone(?Customer $c): string
    {
        $cfg = config('corral.text_hours');
        $zip = substr((string) $c?->zip, 0, 3);

        return in_array($zip, $cfg['mountain_zips'], true) ? 'America/Denver' : $cfg['timezone'];
    }

    /** [start hour, end hour] for routine texts to this customer: their own window if they set one, else 9 AM - 8 PM. */
    public static function window(?Customer $c): array
    {
        $cfg = config('corral.text_hours');
        if ($c && $c->text_start_hour !== null && $c->text_end_hour !== null && $c->text_start_hour < $c->text_end_hour) {
            return [max($cfg['earliest'], $c->text_start_hour), min($cfg['latest'], $c->text_end_hour)];
        }

        return [$cfg['start'], $cfg['end']];
    }

    /** "9 AM – 8 PM" */
    public static function windowLabel(?Customer $c): string
    {
        [$s, $e] = self::window($c);

        return self::hourLabel($s).' – '.self::hourLabel($e);
    }

    public static function hourLabel(int $h): string
    {
        return ($h % 12 ?: 12).' '.($h < 12 ? 'AM' : 'PM');
    }

    /** Can a text go to this customer right now? */
    public static function open(?Customer $c, ?Carbon $at = null): bool
    {
        $local = ($at ?? now())->copy()->setTimezone(self::timezone($c));
        [$start, $end] = self::window($c);

        return $local->hour >= $start && $local->hour < $end;
    }

    /** Their next 9 AM (in UTC, for storing), or now if texts can go now. */
    public static function nextOpen(?Customer $c, ?Carbon $at = null): Carbon
    {
        $at ??= now();
        if (self::open($c, $at)) {
            return $at->copy();
        }
        $local = $at->copy()->setTimezone(self::timezone($c));
        $start = $local->copy()->setTime(self::window($c)[0], 0);
        if ($local->gte($start)) {
            $start->addDay();
        }

        return $start->setTimezone('UTC');
    }

    /** "9:00 AM their time (Sat 12/6)": when a held text goes */
    public static function describe(?Customer $c, Carbon $when): string
    {
        $local = $when->copy()->setTimezone(self::timezone($c));

        return $local->format('g:i A').' their time ('.$local->format('D n/j').')';
    }

    /**
     * The status and send time for a text going out now: queued, or (routine, outside 9 AM - 8 PM) held until their
     * 9 AM. An urgent text (a key of text_hours.urgent: outage, emergency …) always goes now.
     */
    public static function forNewText(?Customer $c, bool $ready, ?string $urgency = null): array
    {
        $urgency = array_key_exists((string) $urgency, config('corral.text_hours.urgent')) ? $urgency : null;
        if (! $ready) {
            return ['status' => 'not sent', 'send_after' => null, 'urgency' => $urgency];
        }

        return $urgency || self::open($c) ? ['status' => 'queued', 'send_after' => null, 'urgency' => $urgency]
            : ['status' => 'held', 'send_after' => self::nextOpen($c), 'urgency' => null];
    }

    /** "Routine (9 AM - 8 PM)" or "Urgent: Outage". */
    public static function label(?string $urgency): string
    {
        return $urgency ? 'Urgent: '.(config('corral.text_hours.urgent')[$urgency] ?? $urgency) : 'Routine';
    }
}
