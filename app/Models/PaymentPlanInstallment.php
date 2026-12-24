<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentPlanInstallment extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'amount' => 'decimal:2', 'paid_at' => 'datetime', 'missed_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PaymentPlan::class, 'payment_plan_id');
    }

    public function state(): string
    {
        return $this->paid_at ? 'Paid' : ($this->missed_at ? 'Missed' : ($this->due_on->isPast() && ! $this->due_on->isToday() ? 'Late' : 'Due'));
    }
}
