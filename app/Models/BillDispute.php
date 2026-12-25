<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer questioning a bill (Corral → Bill Disputes): looked into by due_by, then credited or denied */
class BillDispute extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_by' => 'date', 'resolved_at' => 'datetime', 'overdue_noticed_at' => 'datetime', 'amount' => 'float', 'credit_amount' => 'float'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
