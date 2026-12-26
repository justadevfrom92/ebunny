<?php

namespace Tests\Ci;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Helpers for the CI sweeps: every route of the app, filled in with sample records, and a "did anything change?" check.
 */
trait RouteSweep
{
    /** Routes whose address starts with $prefix, for these methods, with sample records filled in: [[method, url, route name], …] */
    protected function sweepRoutes(string $prefix, array $methods, array $skipNames = []): Collection
    {
        return collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => str_starts_with($r->uri(), $prefix) && $r->getName())
            ->reject(fn (Route $r) => collect($skipNames)->contains(fn ($p) => Str::is($p, $r->getName())))
            ->flatMap(fn (Route $r) => collect(array_intersect($r->methods(), $methods))->map(fn ($m) => [$m, $this->sampleUrl($r), $r->getName()]))
            ->filter(fn ($x) => $x[1] !== null)->unique(fn ($x) => $x[0].$x[1])->values();
    }

    /** The route's address with the first record of each {record} it takes; null when a part isn't a record (or there's none) */
    protected function sampleUrl(Route $route): ?string
    {
        $params = [];
        foreach ($route->signatureParameters(['subClass' => Model::class]) as $param) {
            $class = $param->getType()?->getName();
            $record = $class ? $class::query()->orderBy((new $class)->getKeyName())->first() : null;
            if (! $record) {
                return null;
            }
            $params[$param->getName()] = $record;
        }
        if (array_diff($route->parameterNames(), array_keys($params))) {
            return null;
        }
        try {
            return parse_url(route($route->getName(), $params), PHP_URL_PATH);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Row counts of every table, to prove a refused request saved nothing */
    protected function tableCounts(): array
    {
        $skip = ['sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches', 'account_views', 'user_sign_ins', 'page_views', 'site_visits', 'history', 'histories', 'security_events'];

        return collect(Schema::getTableListing())->map(fn ($t) => str_contains($t, '.') ? substr($t, strpos($t, '.') + 1) : $t)
            ->reject(fn ($t) => in_array($t, $skip, true) || str_starts_with($t, 'sqlite_'))
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }

    /** Run a request inside a savepoint that's rolled back, so one request can't change what the next one sees */
    protected function isolated(callable $request): TestResponse
    {
        DB::beginTransaction();
        try {
            return $request();
        } finally {
            DB::rollBack();
        }
    }

    /** Fail with every bad row listed, not just the first */
    protected function assertNoProblems(array $problems, string $what): void
    {
        $this->assertSame([], $problems, $what.":\n".implode("\n", array_slice($problems, 0, 40)).(count($problems) > 40 ? "\n…and ".(count($problems) - 40).' more' : ''));
    }
}
