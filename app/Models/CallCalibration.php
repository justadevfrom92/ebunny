<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A scoring check: several Leads score the same call, then compare (Corral → Scoring Checks). */
class CallCalibration extends Model
{
    protected $guarded = ['id'];

    public function call(): BelongsTo
    {
        return $this->belongsTo(Phonecall::class, 'phonecall_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(CallCalibrationScore::class);
    }

    /** Per item: each scorer's score, the spread (highest − lowest) and whether they disagree (spread of 2: one said no, one said yes) */
    public function compare(): array
    {
        $scores = $this->scores->load('reviewer');
        $out = [];
        foreach (config('corral.call_review') as $k => $label) {
            $vals = $scores->map(fn ($s) => (int) ($s->scores[$k] ?? 0));
            $spread = $vals->isEmpty() ? 0 : $vals->max() - $vals->min();
            $out[$k] = ['label' => $label, 'by' => $scores->mapWithKeys(fn ($s) => [$s->reviewer_id => (int) ($s->scores[$k] ?? 0)])->all(), 'spread' => $spread];
        }

        return $out;
    }
}
