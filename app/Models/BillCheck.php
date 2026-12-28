<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Looking over a sample of one bill run (every bill dated the same day) before it's released (Caboose → Bill Check). */
class BillCheck extends Model
{
    public const STATUSES = ['checking' => ['Being checked', 'warn'], 'released' => ['Released', 'ok'], 'held' => ['Held', 'bad']];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['billed_on' => 'date', 'sample' => 'array', 'marks' => 'array', 'decided_at' => 'datetime'];
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function bills(): Collection
    {
        return Bill::with('customer')->whereIn('id', $this->sample ?? [])->orderBy('id')->get();
    }

    public function runSize(): int
    {
        return Bill::whereDate('billed_on', $this->billed_on)->count();
    }

    /** [looked at, problems] */
    public function tally(): array
    {
        $m = collect($this->marks ?? []);

        return [$m->count(), $m->where('ok', false)->count()];
    }

    /** Start a check for a bill run, picking the sample (config billing.bill_check_sample) */
    public static function start(string $date): self
    {
        if ($found = self::whereDate('billed_on', $date)->first()) {
            return $found;
        }
        $ids = Bill::whereDate('billed_on', $date)->inRandomOrder()->limit((int) config('billing.bill_check_sample'))->pluck('id')->all();

        return self::create(['billed_on' => $date, 'sample' => $ids, 'marks' => []]);
    }
}
