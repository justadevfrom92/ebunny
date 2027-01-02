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
        return ['active' => 'boolean', 'credit' => 'float', 'starts_on' => 'date', 'ends_on' => 'date', 'max_uses' => 'integer', 'new_customers_only' => 'boolean', 'percent_off' => 'float'];
    }

    public function isLive(): bool
    {
        return $this->active && (! $this->starts_on || $this->starts_on->lte(today())) && (! $this->ends_on || $this->ends_on->gte(today())) && ! $this->usedUp();
    }

    /** Used at Shop checkout (dollars or a percent off the items) rather than on sign-ups (a bill credit). */
    public function isShop(): bool
    {
        return $this->applies_to === 'shop';
    }

    /** Orders placed with this code: sign-ups, or Shop orders that weren't canceled */
    public function uses(): int
    {
        return $this->isShop()
            ? ShopOrder::whereRaw('upper(promo_code) = ?', [$this->code])->where('status', '!=', 'Canceled')->count()
            : Customer::whereRaw('upper(promo_code) = ?', [$this->code])->count();
    }

    /** What a Shop code takes off: "10% off" or "$15.00 off" */
    public function offLabel(): string
    {
        return $this->percent_off ? rtrim(rtrim(number_format($this->percent_off, 2), '0'), '.').'% off' : '$'.number_format($this->credit, 2).' off';
    }

    /** How much a Shop code takes off this much in items (after bundle savings). */
    public function shopDiscount(float $amount): float
    {
        return round(max(0, min($amount, $this->percent_off ? $amount * $this->percent_off / 100 : $this->credit)), 2);
    }

    /** Why a Shop code can't go on this account's order (null when it can). New customers only means a first Shop order. */
    public function whyNotShop(Customer $c): ?string
    {
        return match (true) {
            ! $this->isShop() => 'it is for electricity sign-ups, not the Shop',
            ! $this->active => 'it is no longer offered',
            $this->starts_on && $this->starts_on->isAfter(today()) => 'it starts '.$this->starts_on->format('M j, Y'),
            $this->ends_on && $this->ends_on->isBefore(today()) => 'it ended '.$this->ends_on->format('M j, Y'),
            $this->usedUp() => 'it has been used the most times allowed',
            $this->new_customers_only && ShopOrder::where('customer_id', $c->id)->where('status', '!=', 'Canceled')->exists() => 'it is for a first Shop order only',
            default => null,
        };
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
            $this->isShop() => 'it is for the Shop, not electricity sign-ups',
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
