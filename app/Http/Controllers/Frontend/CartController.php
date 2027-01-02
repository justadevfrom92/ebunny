<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\ShopOrder;
use App\Services\Cart;
use App\Support\ShopFollowUps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The Shop cart (/shop/cart): add, change quantities, remove, and go to checkout in My Account. */
class CartController extends Controller
{
    public function show(Cart $cart): View
    {
        return view('frontend.shop.cart', ['cart' => $cart->summary(), 'saved' => $cart->savedProducts()]);
    }

    public function add(Request $request, Cart $cart): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['sku' => ['required', Rule::in(ShopController::products()->pluck('sku')->all())], 'qty' => ['nullable', 'integer', 'min:1', 'max:10']]);
        $p = ShopController::products()->firstWhere('sku', $data['sku']);
        abort_unless($p['stock'], 422, 'That item is out of stock.');
        $before = $cart->items()[$data['sku']] ?? 0;
        $now = $cart->add($data['sku'], (int) ($data['qty'] ?? 1));
        // Over the product's per-account limit: nothing more added, and the limit says why
        $message = $cart->capped && $now <= $before ? $cart->capped : $p['name'].' added to your cart.'.($cart->capped ? ' '.$cart->capped : '');

        return $request->expectsJson()
            ? response()->json(['count' => $cart->count(), 'message' => $message], $cart->capped && $now <= $before ? 422 : 200)
            : redirect()->route('shop.cart')->with('status', $message);
    }

    public function update(Request $request, Cart $cart, string $sku): RedirectResponse
    {
        $cart->set($sku, (int) $request->validate(['qty' => ['required', 'integer', 'min:0', 'max:10']])['qty']);

        return redirect()->route('shop.cart')->with('status', $cart->capped ? 'Cart updated. '.$cart->capped : 'Cart updated.');
    }

    public function remove(Cart $cart, string $sku): RedirectResponse
    {
        $cart->set($sku, 0);

        return redirect()->route('shop.cart')->with('status', 'Removed from your cart.');
    }

    /** The Yes / No links in the "Did your order arrive?" email. */
    public function arrived(string $token, string $answer): View
    {
        $order = ShopOrder::where('arrival_token', $token)->first();
        if ($order) {
            ShopFollowUps::arrived($order, $answer);
        }

        return view('frontend.answer', ['title' => 'Thanks for Telling Us', 'ok' => (bool) $order,
            'message' => $order?->fresh()->arrival_answer === 'yes' ? 'Great, enjoy your order! Thank you.' : 'Sorry it hasn\'t arrived. We\'re looking into order '.$order?->number.' and will contact you.']);
    }

    /** Out of the cart, kept in Saved for Later below it. */
    public function saveForLater(Cart $cart, string $sku): RedirectResponse
    {
        abort_unless(isset($cart->items()[strtoupper($sku)]), 404);
        $cart->saveForLater($sku);

        return redirect()->route('shop.cart')->with('status', 'Saved for later.');
    }

    public function moveToCart(Cart $cart, string $sku): RedirectResponse
    {
        abort_unless(in_array(strtoupper($sku), $cart->saved(), true), 404);
        $p = ShopController::products()->firstWhere('sku', strtoupper($sku));
        if (! $p || ! $p['stock']) {
            return redirect()->route('shop.cart')->with('status', ($p['name'] ?? 'That item').' is out of stock right now. It stays in Saved for Later.');
        }
        $cart->moveToCart($sku);

        return redirect()->route('shop.cart')->with('status', $cart->capped ?: 'Moved to your cart.');
    }

    public function removeSaved(Cart $cart, string $sku): RedirectResponse
    {
        $cart->removeSaved($sku);

        return redirect()->route('shop.cart')->with('status', 'Removed from Saved for Later.');
    }
}
