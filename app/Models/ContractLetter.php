<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A contract end letter: printed, then mailed (Corral → Contract Letters) */
class ContractLetter extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['printed_at' => 'datetime', 'mailed_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(PlanTerm::class, 'plan_term_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }

    public function mailer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mailed_by');
    }
}
