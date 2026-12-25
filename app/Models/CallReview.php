<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Lead's quality score of one phone call (config corral.call_review items, 0 – 2 each) */
class CallReview extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'percent' => 'float'];
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(Phonecall::class, 'phonecall_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public static function percentOf(array $scores): float
    {
        $max = count(config('corral.call_review')) * 2;

        return $max ? round(array_sum($scores) / $max * 100, 1) : 0.0;
    }
}
