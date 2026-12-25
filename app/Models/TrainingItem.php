<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A step in the new-hire training checklist (Account → Training): optional link to a Staff Guide how-to */
class TrainingItem extends Model
{
    protected $guarded = ['id'];

    public function article(): BelongsTo
    {
        return $this->belongsTo(GuideArticle::class, 'guide_article_id');
    }
}
