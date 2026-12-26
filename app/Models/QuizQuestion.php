<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A multiple-choice question about a Staff Guide how-to. */
class QuizQuestion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['choices' => 'array', 'answer' => 'integer'];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(GuideArticle::class, 'guide_article_id');
    }
}
