<?php

namespace App\Models;

use App\Models\Concerns\RecordsHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bill extends Model
{
    use RecordsHistory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'kwh' => 'integer', 'billed_on' => 'date', 'period_start' => 'date', 'period_end' => 'date',
            'due_on' => 'date', 'paid_on' => 'date', 'amount_paid' => 'float', 'balance_after' => 'float', 'ontime' => 'boolean', 'held_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(BillCharge::class)->orderBy('position')->orderBy('id');
    }

    /** The bill before this one on the account */
    public function previous(): ?self
    {
        return self::where('customer_id', $this->customer_id)->where('billed_on', '<', $this->billed_on)->orderByDesc('billed_on')->orderByDesc('id')->first();
    }

    /** Days in the billing period (start and end both count). */
    public function days(): int
    {
        return $this->period_start && $this->period_end ? (int) $this->period_start->diffInDays($this->period_end) + 1 : 30;
    }
}
