<?php

namespace App\Models;

use App\Models\Concerns\RecordsHistory;
use App\Support\Feature;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One feature's on/off switch (Sheriff → Feature Switches). A feature with no row is on. */
class FeatureSwitch extends Model
{
    use RecordsHistory;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saved(fn () => Feature::flush());
        static::deleted(fn () => Feature::flush());
    }

    protected function casts(): array
    {
        return ['on' => 'boolean'];
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function historyLabel(): string
    {
        return (config('admin.feature_switches.'.$this->key)[1] ?? $this->key).' '.($this->on ? 'on' : 'off');
    }
}
