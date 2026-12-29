<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\ApiLog;
use App\Support\OnCall;
use Illuminate\Support\Facades\Cache;

/**
 * Every 15 minutes: an outside connection (API) failing a lot in the last `minutes` (at least `min_failures`
 * calls and `min_percent` of them failed) tells Sheriff, at most once an hour per connection.
 * Thresholds: config admin.api_spikes (defaults to confirm).
 */
class ApiErrorSpikesCommand extends TrackedCommand
{
    protected $signature = 'et:api-error-spikes {--user= : ID of the admin who ran it}';

    protected $description = 'Tell Sheriff when an outside connection starts failing';

    /** [api => [calls, failed, percent]] for connections over the thresholds now */
    public static function spikes(): array
    {
        $cfg = config('admin.api_spikes');
        $out = [];
        $rows = ApiLog::where('created_at', '>=', now()->subMinutes((int) $cfg['minutes']))->selectRaw('api, count(*) as calls, sum(case when status >= 400 then 1 else 0 end) as failed')->groupBy('api')->get();
        foreach ($rows as $r) {
            $pct = $r->calls ? (int) round($r->failed * 100 / $r->calls) : 0;
            if ($r->failed >= $cfg['min_failures'] && $pct >= $cfg['min_percent']) {
                $out[$r->api] = [(int) $r->calls, (int) $r->failed, $pct];
            }
        }

        return $out;
    }

    protected function work(): array
    {
        $told = 0;
        $spikes = self::spikes();
        foreach ($spikes as $api => [$calls, $failed, $pct]) {
            if (! Cache::add('api-spike:'.$api, 1, now()->addHour())) {
                continue;
            }
            $key = collect(config('admin.integrations'))->search(fn ($i) => $i['name'] === $api);
            OnCall::alert(AdminNotification::appUsers('sheriff'), 'api_spike', $api.' is failing',
                $failed.' of '.$calls.' calls failed ('.$pct.'%) in the last '.config('admin.api_spikes.minutes').' minutes.', $key ? route('sheriff.integrations.show', $key) : route('sheriff.integrations.index'));
            $told++;
        }

        return [$spikes ? 'Warning' : 'OK', $spikes ? count($spikes).' '.str('connection')->plural(count($spikes)).' failing: '.implode(', ', array_keys($spikes)).($told ? '' : ' (already told this hour).') : 'No connection is failing.'];
    }
}
