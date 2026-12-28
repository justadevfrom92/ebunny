<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rodeo → Sign-up Drop-off: which step of website sign-up people reach. Each browser visit is a hash of its
 * session id (nothing personal); each step is counted once per visit.
 */
class SignupSteps
{
    public const STEPS = ['started' => 'Opened sign-up', 'address' => 'Entered an address', 'plan' => 'Picked a plan', 'about' => 'Entered their details', 'done' => 'Signed up'];

    public static function reached(Request $request, string $step, ?string $msid = null): void
    {
        if (! $request->hasSession()) {
            return;
        }
        $visit = hash('sha256', $request->session()->getId().'|'.config('app.key'));
        DB::table('signup_steps')->insertOrIgnore(['visit' => $visit, 'step' => $step, 'msid' => $msid ? mb_substr($msid, 0, 20) : null, 'created_at' => now()]);
    }

    /** Visits reaching each step between two days (by the day the visit opened sign-up), optionally for one MSID */
    public static function counts(Carbon $from, Carbon $to, ?string $msid = null): array
    {
        $visits = DB::table('signup_steps')->where('step', 'started')->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($msid, fn ($q) => $q->where('msid', $msid))->pluck('visit');
        $by = $visits->isEmpty() ? collect() : DB::table('signup_steps')->whereIn('visit', $visits)->selectRaw('step, count(*) n')->groupBy('step')->pluck('n', 'step');

        return collect(self::STEPS)->map(fn ($l, $k) => (int) ($by[$k] ?? 0))->all();
    }

    /** The last $weeks weeks, newest first: [['from', 'to', counts]] */
    public static function weeks(int $weeks, ?string $msid = null): Collection
    {
        return collect(range(0, $weeks - 1))->map(function ($i) use ($msid) {
            $from = today()->startOfWeek()->subWeeks($i);
            $to = $from->copy()->endOfWeek();

            return ['from' => $from, 'to' => $to, 'counts' => self::counts($from, $to, $msid)];
        });
    }
}
