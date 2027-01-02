<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A content block placed in one zone of a page. */
class PageComponent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['vars' => 'array'];
    }

    /** Adding, changing or removing a component counts as editing its page. */
    protected static function booted(): void
    {
        $touch = function (PageComponent $c) {
            if (auth()->check() && $c->page_id) {
                Page::whereKey($c->page_id)->update(['updated_at' => now(), 'updated_by' => auth()->id()]);
            }
        };
        static::saved($touch);
        static::deleted($touch);
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(ContentBlock::class, 'content_block_id');
    }
}
