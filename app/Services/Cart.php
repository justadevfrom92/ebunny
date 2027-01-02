<?php

namespace App\Services;

use App\Http\Controllers\Frontend\ShopController;
use App\Models\Customer;
use App\Models\PromoCode;
use App\Models\ShopBundle;
use App\Models\ShopCart;
use App\Models\ShopOrder;
use App\Models\ShopProduct;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The Shop cart. Signed in to My Account, it is kept on the account (so it follows the customer to any device and
 * staff can fill it from Corral); signed out, it is kept in the visitor's session and moves onto the account at
 * sign-in. Protection plans are added to the electricity bill monthly instead of charged today.
 */
class Cart
{
    private const KEY = 'shop_cart';

    private const SAVED = 'shop_saved';

    public const TAX = 0.0825;

    /** Shop items that are protection plans → their product name in My Account → Products & Protections. */
    public const PROTECTION = ['PR-500' => 'Surge Protection Program', 'PR-510' => 'Air Conditioning Protection Program',
        'PR-520' => 'Electric System Protection Program', 'PR-530' => 'Electric Vehicle Charger Protection Program'];

    /** Why the last set() gave fewer than asked (the product's per-account limit), or null. */
    public ?string $capped = null;

    private ?ShopCart $row = null;

    /** The signed-in customer whose account holds the cart, or null when signed out. */
    public function owner(): ?Customer
    {
        return auth('customer')->user();
    }

    /** The account's cart row; a cart built while signed out moves onto it (quantities added together). */
    private function row(): ?ShopCart
    {
        $c = $this->owner();
        if (! $c) {
            return null;
        }
        if (! $this->row || $this->row->customer_id !== $c->id) {
            $this->row = ShopCart::firstOrNew(['customer_id' => $c->id]);
            $guest = session(self::KEY, []);
            $guestSaved = session(self::SAVED, []);
            if ($guest || $guestSaved) {
                $items = $this->row->items ?? [];
                foreach ($guest as $sku => $q) {
                    $items[$sku] = min(isset(self::PROTECTION[$sku]) ? 1 : 10, ($items[$sku] ?? 0) + $q);
                }
                $this->row->fill(['items' => $items, 'saved' => array_values(array_unique(array_merge($this->row->saved ?? [], $guestSaved))), 'reminded_at' => null])->save();
                session()->forget([self::KEY, self::SAVED]);
            }
        }

        return $this->row;
    }

    public function items(): array
    {
        $row = $this->row();

        return $row ? ($row->items ?? []) : session(self::KEY, []);
    }

    /** Skus saved for later (not in the cart, not in the totals). */
    public function saved(): array
    {
        $row = $this->row();

        return $row ? ($row->saved ?? []) : session(self::SAVED, []);
    }

    private function write(array $items, ?array $saved = null): void
    {
        $saved = array_values(array_unique($saved ?? $this->saved()));
        if ($row = $this->row()) {
            // A changed cart gets a fresh reminder if it's left again
            $row->fill(['items' => $items, 'saved' => $saved, 'reminded_at' => $items !== ($row->items ?? []) ? null : $row->reminded_at])->save();

            return;
        }
        session([self::KEY => $items, self::SAVED => $saved]);
    }

    public function count(): int
    {
        return (int) array_sum($this->items());
    }

    public function set(string $sku, int $qty): int
    {
        $sku = strtoupper($sku);
        $this->capped = null;
        $items = $this->items();
        $qty = min(isset(self::PROTECTION[$sku]) ? 1 : 10, $qty);
        if ($qty > 0 && ($c = $this->owner()) && ($left = self::remaining($c, $sku)) !== null && $qty > $left) {
            $qty = $left;
            $this->capped = self::limitMessage($c, $sku);
        }
        $qty <= 0 ? Arr::forget($items, $sku) : $items[$sku] = $qty;
        $this->write($items);

        return max(0, $qty);
    }

    public function add(string $sku, int $qty = 1): int
    {
        return $this->set($sku, ($this->items()[strtoupper($sku)] ?? 0) + max(1, $qty));
    }

    /** Out of the cart into Saved for Later. */
    public function saveForLater(string $sku): void
    {
        $sku = strtoupper($sku);
        $items = $this->items();
        Arr::forget($items, $sku);
        $this->write($items, array_merge($this->saved(), [$sku]));
    }

    /** Back from Saved for Later into the cart (one of it). */
    public function moveToCart(string $sku): int
    {
        $sku = strtoupper($sku);
        $this->write($this->items(), array_diff($this->saved(), [$sku]));

        return $this->add($sku);
    }

    public function removeSaved(string $sku): void
    {
        $this->write($this->items(), array_diff($this->saved(), [strtoupper($sku)]));
    }

    public function clear(): void
    {
        if ($row = $this->row()) {
            $row->fill(['items' => [], 'reminded_at' => null, 'filled_by' => null])->save();

            return;
        }
        session()->forget(self::KEY);
    }

    /** Staff filled this account's cart from Corral (it replaces what was there; saved-for-later stays). */
    public static function fillFor(Customer $c, array $items, ?User $by): ShopCart
    {
        $row = ShopCart::firstOrNew(['customer_id' => $c->id]);
        $row->fill(['items' => $items, 'filled_by' => $by?->id, 'reminded_at' => null])->save();

        return $row;
    }

    /** How many more of $sku this account may buy (the product's limit less what it already ordered), or null for no limit. */
    public static function remaining(Customer $c, string $sku): ?int
    {
        $limit = ShopProduct::where('sku', strtoupper($sku))->value('limit_per_account');
        if (! $limit) {
            return null;
        }
        $bought = ShopOrder::where('customer_id', $c->id)->where('status', '!=', 'Canceled')->pluck('items')->flatten(1)->where('sku', strtoupper($sku))->sum('qty');

        return max(0, $limit - (int) $bought);
    }

    public static function limitMessage(Customer $c, string $sku): string
    {
        $p = ShopProduct::where('sku', strtoupper($sku))->first();
        $left = self::remaining($c, $sku);

        return $p->name.' is limited to '.$p->limit_per_account.' per account'.($left < $p->limit_per_account ? ' ('.($left ?: 'none').' left for this account)' : '').'.';
    }

    /** Cart lines with product details, and the totals: due today (goods + tax) and added to the monthly bill (protection plans). */
    public function summary(?PromoCode $promo = null): array
    {
        return self::summarize($this->items(), $this->owner(), $promo);
    }

    /** The saved-for-later products, in the order saved. */
    public function savedProducts(): Collection
    {
        $products = ShopController::products()->keyBy('sku');

        return collect($this->saved())->map(fn ($sku) => $products->get($sku))->filter()->values();
    }

    /** The same summary for any [sku => qty] list (Corral places orders for a customer without a cart). */
    public static function summarize(array $items, ?Customer $for = null, ?PromoCode $promo = null): array
    {
        $products = ShopController::products()->keyBy('sku');
        $lines = collect($items)->map(function ($qty, $sku) use ($products) {
            $p = $products->get($sku);
            if (! $p) {
                return null;
            }
            $monthly = isset(self::PROTECTION[$sku]);

            return $p + ['qty' => $qty, 'monthly' => $monthly, 'line' => round($monthly ? $p['price'] / 12 : $p['price'] * $qty, 2), 'stars_total' => $p['stars'] * $qty];
        })->filter()->values();
        $goods = $lines->where('monthly', false);
        $subtotal = round($goods->sum('line'), 2);
        $bundles = self::bundlesFor($lines->pluck('qty', 'sku')->all());
        $discount = min($subtotal, round(collect($bundles)->sum('savings'), 2));
        // A Shop promo code (checkout only) comes off what's left after bundle savings
        $promoOff = $promo ? $promo->shopDiscount($subtotal - $discount) : 0.0;
        $tax = round(($subtotal - $discount - $promoOff) * self::TAX, 2);
        $over = $for ? $lines->filter(fn ($l) => ($left = self::remaining($for, $l['sku'])) !== null && $l['qty'] > $left)->map(fn ($l) => self::limitMessage($for, $l['sku']))->values() : collect();

        return ['lines' => $lines, 'subtotal' => $subtotal, 'discount' => $discount, 'bundles' => $bundles, 'tax' => $tax, 'shipping' => 0.0, 'total' => round($subtotal - $discount - $promoOff + $tax, 2),
            'promo' => $promo ? ['code' => $promo->code, 'label' => $promo->offLabel(), 'amount' => $promoOff] : null,
            'monthly' => round($lines->where('monthly', true)->sum('line'), 2), 'stars' => (int) $lines->sum('stars_total'), 'count' => (int) $lines->sum('qty'),
            'unavailable' => $lines->where('stock', false)->values(), 'over_limit' => $over];
    }

    /**
     * Bundles the cart completes: [name, times, savings]. Biggest savings first, and each item counts toward
     * one bundle only (two thermostats and one plan make one thermostat + plan bundle).
     */
    public static function bundlesFor(array $qty): array
    {
        $out = [];
        foreach (ShopBundle::where('active', true)->orderByDesc('savings')->get() as $b) {
            $skus = array_values(array_unique($b->skus ?? []));
            if (count($skus) < 2) {
                continue;
            }
            $times = min(array_map(fn ($s) => (int) ($qty[$s] ?? 0), $skus));
            if ($times < 1) {
                continue;
            }
            foreach ($skus as $s) {
                $qty[$s] -= $times;
            }
            $out[] = ['id' => $b->id, 'name' => $b->name, 'times' => $times, 'savings' => round((float) $b->savings * $times, 2)];
        }

        return $out;
    }

    public function lines(): Collection
    {
        return $this->summary()['lines'];
    }
}
