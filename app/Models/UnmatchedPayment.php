<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A payment received without an account to put it on (Caboose → Unmatched Payments). */
class UnmatchedPayment extends Model
{
    public const STATUSES = ['open' => ['Waiting', 'warn'], 'applied' => ['Put on an account', 'ok'], 'returned' => ['Sent back', 'info']];

    public const METHODS = ['Check', 'Money Order', 'Cash', 'Wire', 'Bank Transfer', 'Pay Center'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'amount' => 'float', 'resolved_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** Accounts it might belong to: the reference is an account number, the payer's name matches, or the amount is exactly what's owed */
    public function suggestions()
    {
        $ref = preg_replace('/\D/', '', (string) $this->reference);
        $q = Customer::query()->whereNull('merged_into_id')->where(function ($w) use ($ref) {
            $ref !== '' && strlen($ref) >= 6 && $w->orWhere('account', 'like', '%'.$ref.'%');
            $this->payer && $w->orWhere('name', 'like', '%'.trim($this->payer).'%');
            $w->orWhere('balance', $this->amount);
        });

        return $q->limit(3)->get();
    }
}
