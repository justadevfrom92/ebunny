<?php

namespace App\Http\Controllers\Frontend\MyAccount;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\PromoCode;
use App\Models\ShopOrder;
use App\Services\Cart;
use App\Services\ShopCheckout;
use App\Support\ShopInvoicePdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * My Account → Cart & Checkout and Orders. Checkout ships to the service address (or another
 * address), pays with a saved card or adds the amount to the next electricity bill, adds any
 * protection plans to the account, and credits the Rewards stars the items earn.
 */
class CheckoutController extends Controller
{
    private function c(Request $request): Customer
    {
        $login = $request->user('customer');
        $id = $request->session()->get('ma_property');

        return $id && $id !== $login->id ? ($login->properties()->firstWhere('id', $id) ?? $login) : $login;
    }

    private function methods(Request $request, Customer $c)
    {
        return PaymentMethod::whereIn('customer_id', array_unique([$c->id, $request->user('customer')->id]))->whereNull('removed_at')->orderByDesc('autopay')->get();
    }

    /** The Shop promo code entered on this checkout, while it can still be used on this account. */
    private function promo(Request $request, Customer $c): ?PromoCode
    {
        $promo = PromoCode::lookup($request->session()->get('shop_promo'));
        if ($promo && $promo->whyNotShop($c)) {
            $request->session()->forget('shop_promo');

            return null;
        }

        return $promo;
    }

    /** Apply a promo code on the checkout page. */
    public function applyPromo(Request $request): RedirectResponse
    {
        $request->validate(['promo' => ['required', 'string', 'max:30']], ['promo.required' => 'Enter a promo code.']);
        $code = strtoupper(trim((string) $request->input('promo')));
        $promo = PromoCode::lookup($code);
        if (! $promo) {
            return back()->withInput()->withErrors(['promo' => $code.' is not a promo code we have. Check the spelling and try again.']);
        }
        if ($why = $promo->whyNotShop($this->c($request))) {
            return back()->withInput()->withErrors(['promo' => $promo->code.' can\'t be used here: '.$why.'.']);
        }
        $request->session()->put('shop_promo', $promo->code);

        return back()->withInput($request->except('promo', '_token'))->with('status', 'Promo code '.$promo->code.' applied: '.$promo->offLabel().'.');
    }

    public function removePromo(Request $request): RedirectResponse
    {
        $request->session()->forget('shop_promo');

        return back()->withInput($request->except('promo', '_token'))->with('status', 'Promo code removed.');
    }

    public function form(Request $request, Cart $cart): View|RedirectResponse
    {
        $summary = $cart->summary($this->promo($request, $this->c($request)));
        if ($summary['lines']->isEmpty()) {
            return redirect()->route('shop.cart')->with('status', 'Your cart is empty. Add something from the Shop first.');
        }
        $c = $this->c($request);

        return view('frontend.myaccount.checkout', ['c' => $c, 'cart' => $summary, 'methods' => $this->methods($request, $c)]);
    }

    public function place(Request $request, Cart $cart): RedirectResponse
    {
        $hadPromo = $request->session()->get('shop_promo');
        $promo = $this->promo($request, $this->c($request));
        if ($hadPromo && ! $promo) {
            return back()->withInput()->withErrors(['promo' => 'Promo code '.$hadPromo.' came off your order because it can no longer be used. Check your total and place the order again.']);
        }
        $summary = $cart->summary($promo);
        abort_if($summary['lines']->isEmpty(), 422, 'Your cart is empty.');
        if ($summary['unavailable']->isNotEmpty()) {
            return back()->withErrors(['cart' => $summary['unavailable']->pluck('name')->implode(', ').' went out of stock. Remove it from your cart to continue.']);
        }
        if ($summary['over_limit']->isNotEmpty()) {
            return back()->withErrors(['cart' => $summary['over_limit']->implode(' ').' Change the quantity in your cart to continue.']);
        }
        $c = $this->c($request);
        $data = $request->validate([
            'pay_with' => ['required', Rule::in(['card', 'bill'])],
            'method' => ['nullable', 'required_if:pay_with,card', Rule::in($this->methods($request, $c)->pluck('id')->all())],
            'ship' => ['required', Rule::in(['service', 'other'])],
            'street' => ['nullable', 'required_if:ship,other', 'string', 'max:120'],
            'city' => ['nullable', 'required_if:ship,other', 'string', 'max:60'],
            'zip' => ['nullable', 'required_if:ship,other', 'digits:5'],
            'agree' => ['accepted'],
        ], ['agree.accepted' => 'Please agree to the order terms.', 'method.required_if' => 'Pick the card to pay with.']);

        $order = ShopCheckout::place($c, $summary, ['pay_with' => $data['pay_with'], 'method' => $data['method'] ?? null, 'ship_to' => ShopCheckout::shipTo($c, $data)]);
        $cart->clear();
        $request->session()->forget('shop_promo');

        return redirect()->route('myaccount.order', $order)->with('status', 'Thanks! Order '.$order->number.' is placed.');
    }

    public function orders(Request $request): View
    {
        $c = $this->c($request);

        return view('frontend.myaccount.orders', ['c' => $c, 'orders' => ShopOrder::where('customer_id', $c->id)->latest('id')->get()]);
    }

    public function order(Request $request, ShopOrder $order): View
    {
        $c = $this->c($request);
        abort_unless($order->customer_id === $c->id, 404);

        return view('frontend.myaccount.order', ['c' => $c, 'o' => $order->load('method')]);
    }

    public function invoice(Request $request, ShopOrder $order): Response
    {
        abort_unless($order->customer_id === $this->c($request)->id, 404);

        return response(ShopInvoicePdf::make($order), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="invoice-'.$order->number.'.pdf"']);
    }
}
