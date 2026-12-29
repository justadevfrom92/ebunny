<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One month's help article gaps report (Lando → Help Articles) */
class HelpGapRun extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['month' => 'date', 'ran_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(HelpGapItem::class)->orderByDesc('tickets')->orderByDesc('calls');
    }
}
