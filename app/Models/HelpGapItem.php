<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An issue customers asked about in a month, and the closest help article (if any) */
class HelpGapItem extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['open' => 'Needs an article', 'covered' => 'Has an article', 'drafted' => 'Draft started', 'dismissed' => 'Dismissed'];

    protected function casts(): array
    {
        return ['examples' => 'array'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(HelpGapRun::class, 'help_gap_run_id');
    }

    public function closest(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'closest_page_id');
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
