<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** A Payment Arrangement or Deferred Payment Plan: an amount split into monthly installments. */
class PaymentPlan extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['active' => 'Active', 'missed' => 'Missed a Payment', 'completed' => 'Completed'];

    protected function casts(): array
    {
        return ['total' => 'decimal:2'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(PaymentPlanInstallment::class)->orderBy('number');
    }

    /** Split $total into $count monthly installments from $first (cents left over go on the first one). */
    public static function start(Customer $c, string $kind, float $total, int $count, string $first, ?User $user): self
    {
        $plan = self::create(['customer_id' => $c->id, 'kind' => $kind, 'total' => $total, 'user_id' => $user?->id]);
        $cents = (int) round($total * 100);
        $each = intdiv($cents, $count);
        $day = Carbon::parse($first);
        for ($i = 1; $i <= $count; $i++) {
            $plan->installments()->create(['number' => $i, 'due_on' => $day->copy()->addMonthsNoOverflow($i - 1),
                'amount' => ($i === 1 ? $each + $cents - $each * $count : $each) / 100]);
        }

        return $plan;
    }

    public function paid(): float
    {
        return (float) $this->installments->whereNotNull('paid_at')->sum('amount');
    }

    public function nextDue(): ?PaymentPlanInstallment
    {
        return $this->installments->whereNull('paid_at')->first();
    }

    public function tone(): string
    {
        return ['active' => 'info', 'missed' => 'bad', 'completed' => 'ok'][$this->status] ?? '';
    }
}
