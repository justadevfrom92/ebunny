<?php

namespace App\Models;

use App\Models\Concerns\RecordsHistory;
use Illuminate\Database\Eloquent\Model;

class PromoCode extends Model
{
    use RecordsHistory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'credit' => 'float', 'starts_on' => 'date', 'ends_on' => 'date', 'max_uses' => 'integer', 'new_customers_only' => 'boolean'];
    }

    public function isLive(): bool
    {
        return $this->active && (! $this->starts_on || $this->starts_on->lte(today())) && (! $this->ends_on || $this->ends_on->gte(today())) && ! $this->usedUp();
    }

    /** Orders placed with this code */
    public function uses(): int
    {
        return Customer::whereRaw('upper(promo_code) = ?', [$this->code])->count();
    }

    public function usedUp(): bool
    {
        return $this->max_uses !== null && $this->uses() >= $this->max_uses;
    }

    public static function lookup(?string $code): ?self
    {
        return $code ? self::where('code', strtoupper(trim($code)))->first() : null;
    }

    /**
     * Why this code can't go on a sign-up (null when it can): off, not started, ended, used the most times allowed,
     * or for new customers only and an earlier account has the same email, phone or ESIID.
     * $d is the order (email, phone, esiid).
     */
    public function whyNot(array $d = []): ?string
    {
        return match (true) {
            ! $this->active => 'it is no longer offered',
            $this->starts_on && $this->starts_on->isAfter(today()) => 'it starts '.$this->starts_on->format('M j, Y'),
            $this->ends_on && $this->ends_on->isBefore(today()) => 'it ended '.$this->ends_on->format('M j, Y'),
            $this->usedUp() => 'it has been used the most times allowed',
            $this->new_customers_only && self::hadAccount($d) => 'it is for new customers only',
            default => null,
        };
    }

    /** An earlier account with the same email, phone or ESIID */
    public static function hadAccount(array $d): bool
    {
        $email = strtolower(trim((string) ($d['email'] ?? '')));
        $phone = preg_replace('/\D/', '', (string) ($d['phone'] ?? ''));
        $esiid = trim((string) ($d['esiid'] ?? ''));
        if ($email === '' && strlen($phone) < 10 && $esiid === '') {
            return false;
        }

        return Customer::where(function ($q) use ($email, $phone, $esiid) {
            $email !== '' && $q->orWhereRaw('lower(email) = ?', [$email]);
            strlen($phone) >= 10 && $q->orWhere('phone', $phone)->orWhere('phone', substr($phone, 0, 3).'-'.substr($phone, 3, 3).'-'.substr($phone, 6))->orWhere('phone', '('.substr($phone, 0, 3).') '.substr($phone, 3, 3).'-'.substr($phone, 6));
            $esiid !== '' && $q->orWhere('esiid', $esiid);
        })->exists();
    }

    /** What the limits are, for lists: "100 uses · new customers" */
    public function limitsLabel(): string
    {
        return collect([$this->max_uses !== null ? number_format($this->max_uses).' uses' : null, $this->new_customers_only ? 'new customers' : null])->filter()->implode(' · ') ?: 'none';
    }
}
