<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Lead's private note about a staff member (Account → Staff Coaching). The staff member never sees it. */
class CoachingNote extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['follow_up_on' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
