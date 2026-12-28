<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One Lead's scores in a scoring check */
class CallCalibrationScore extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'percent' => 'float'];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
