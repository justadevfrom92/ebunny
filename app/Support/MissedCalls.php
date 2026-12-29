<?php

namespace App\Support;

use App\Models\Callback;
use App\Models\Customer;
use App\Models\Phonecall;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Missed calls: callers who hung up before anyone answered. The phone system posts them to
 * POST /hooks/phone/missed (header X-Phone-Token: PHONE_HOOK_TOKEN in .env); each one becomes a call back
 * at the next open call-back slot, matched to an account by phone number when there is one.
 */
class MissedCalls
{
    public const DISPOSITION = 'Missed';

    public static function record(string $phone, ?string $at = null, int $waitSeconds = 0): Phonecall
    {
        $digits = substr(preg_replace('/\D/', '', $phone), -10);
        $c = strlen($digits) === 10 ? Customer::where('phone', 'like', '%'.substr($digits, 0, 3).'%'.substr($digits, 3, 3).'%'.substr($digits, 6))->orderByDesc('id')->first() : null;

        return Phonecall::create(['customer_id' => $c?->id, 'phone' => $digits ?: $phone, 'direction' => 'inbound', 'started_at' => $at ? Carbon::parse($at) : now(),
            'duration_sec' => max(0, $waitSeconds), 'disposition' => self::DISPOSITION]);
    }

    /** The next open call-back time (business days and hours in config corral.callbacks) */
    public static function nextSlot(): Carbon
    {
        foreach (array_keys(Callback::days()) as $day) {
            if ($t = Callback::slots($day)->keys()->first()) {
                return Callback::at($day, $t) ?? now();
            }
        }

        return now();
    }

    /** Missed calls that don't have a call back yet */
    public static function waiting(): Collection
    {
        return Phonecall::where('disposition', self::DISPOSITION)->whereNull('callback_id')->orderBy('started_at')->get();
    }

    /** Turn each waiting missed call into a call back (one per number per day) */
    public static function queue(): int
    {
        $n = 0;
        foreach (self::waiting() as $call) {
            $same = Phonecall::where('disposition', self::DISPOSITION)->where('phone', $call->phone)->whereNotNull('callback_id')
                ->whereDate('started_at', $call->started_at->toDateString())->value('callback_id');
            $cb = $same ? Callback::find($same) : null;
            if (! $cb) {
                $cb = Callback::create(['customer_id' => $call->customer_id, 'phone' => $call->phone, 'call_at' => self::nextSlot(),
                    'reason' => 'Missed call', 'details' => 'Called '.$call->started_at->timezone(Callback::tz())->format('n/j g:i A').' and hung up after '.$call->duration_sec.' seconds waiting.',
                    'via' => 'phone', 'status' => 'open']);
                $n++;
            }
            $call->forceFill(['callback_id' => $cb->id])->save();
        }

        return $n;
    }
}
