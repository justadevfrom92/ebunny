<?php

namespace App\Models;

use App\Models\Concerns\RecordsHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A refund of a credit balance or deposit: requested, then approved (needs the refunds right) and paid. */
class Refund extends Model
{
    use RecordsHistory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'decided_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    /** The most that can be refunded: the deposit held, or the credit balance */
    public static function limitFor(Customer $c, string $kind): float
    {
        return max(0, $kind === 'deposit' ? (float) $c->deposit_held : -(float) $c->balance);
    }

    /** Tell everyone who can approve refunds that one is waiting */
    public function notifyApprovers(): void
    {
        AdminNotification::notify(User::where('active', true)->get()->filter(fn ($u) => $u->hasPerm('refunds') && $u->id !== $this->requested_by),
            'refund', 'Refund to approve: $'.number_format($this->amount, 2).' for '.$this->customer->account,
            ucfirst($this->kind).' refund by '.$this->method.'. '.$this->reason, route('caboose.refunds.show', $this));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function historyName(): array
    {
        return ['ItemRefund_model', 'Payments'];
    }

    public function historyLabel(): string
    {
        return 'Refund $'.number_format($this->amount, 2).' ('.$this->status.')';
    }
}
