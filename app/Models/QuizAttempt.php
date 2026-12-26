<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One try at a Staff Guide quiz. */
class QuizAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['answers' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(GuideArticle::class, 'guide_article_id');
    }

    public function percent(): int
    {
        return $this->total ? (int) round($this->score / $this->total * 100) : 0;
    }
}
