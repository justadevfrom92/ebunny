<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file someone downloaded or exported from the admin (Sheriff → Export Log). */
class ExportLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    /** "Orders summary (CSV)" from the route, for the list. */
    public function what(): string
    {
        return $this->file ?: (string) str($this->route ?? 'download')->replace(['.', '-'], ' ')->title();
    }
}
