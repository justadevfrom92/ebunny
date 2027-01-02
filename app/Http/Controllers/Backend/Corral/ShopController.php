<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\ShopBundle;
use App\Models\ShopOrder;
use App\Models\ShopProduct;
use App\Services\AccountActions;
use App\Services\Cart;
use App\Services\ShopCheckout;
use App\Support\CustomerFinder;
use App\Support\CustomerReminders;
use App\Support\CustomerText;
use App\Support\ShopInvoicePdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Corral → Products: the website Shop's products (add and edit them), every shop order, and ordering for a
 * customer on the phone the same way they would on the website (cart, payment, shipping, stars).
 */
class ShopController extends Controller
{
    public function index(Request $request): View
    {
        $cats = config('shop.categories');
        $cat = array_key_exists((string) $request->query('cat'), $cats) ? $request->query('cat') : null;
        $sold = collect(ShopOrder::pluck('items')->flatten(1))->groupBy('sku')->map(fn ($l) => $l->sum('qty'));

        return view('backend.corral.shop.index', ['cats' => $cats, 'cat' => $cat, 'sold' => $sold,
            'products' => ShopProduct::when($cat, fn ($q) => $q->where('cat', $cat))->orderBy('position')->orderBy('id')->paginate(10)->withQueryString(),
            'counts' => ShopProduct::selectRaw('cat, count(*) as n')->groupBy('cat')->pluck('n', 'cat')]);
    }

    public function show(Request $request, ShopProduct $product): View
    {
        $orders = ShopOrder::with('customer')->latest('id')->get()->filter(fn ($o) => collect($o->items)->contains('sku', $product->sku))->take(10);

        return view('backend.corral.shop.show', ['p' => $product, 'cats' => config('shop.categories'), 'orders' => $orders,
            'sold' => collect(ShopOrder::pluck('items')->flatten(1))->where('sku', $product->sku)->sum('qty'),
            'found' => CustomerFinder::search($request->query(CustomerFinder::PARAM))]);
    }

    public function form(?ShopProduct $product = null): View
    {
        return view('backend.corral.shop.form', ['p' => $product ?? new ShopProduct(['active' => true, 'stock' => true, 'icon' => 'plug', 'cat' => array_key_first(config('shop.categories'))]),
            'cats' => config('shop.categories')]);
    }

    public function save(Request $request, ?ShopProduct $product = null): RedirectResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'alpha_dash', 'max:20', Rule::unique('shop_products', 'sku')->ignore($product)],
            'name' => ['required', 'string', 'max:120'],
            'cat' => ['required', Rule::in(array_keys(config('shop.categories')))],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'was' => ['nullable', 'numeric', 'gt:price', 'max:100000'],
            'stars' => ['required', 'integer', 'min:0', 'max:100000'],
            'badge' => ['nullable', 'string', 'max:40'],
            'icon' => ['required', Rule::in(ShopProduct::ICONS)],
            'blurb' => ['nullable', 'string', 'max:300'],
            'limit_per_account' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], ['was.gt' => 'The "was" price has to be higher than the price (it shows as a sale).']);
        $data['sku'] = strtoupper($data['sku']);
        $data['stock'] = $request->boolean('stock');
        $data['active'] = $request->boolean('active');
        if (! $product) {
            $data['position'] = (int) ShopProduct::max('position') + 1;
        }
        $product = $product ? tap($product)->update($data) : ShopProduct::create($data);

        return redirect()->route('corral.shop.show', $product)->with('status', $product->name.' saved.'.($product->active ? ' It\'s in the website Shop.' : ' It\'s hidden from the website Shop.'));
    }

    public function orders(Request $request): View
    {
        $status = in_array($request->query('status'), ['Placed', 'Shipped', 'Delivered', 'Canceled'], true) ? $request->query('status') : null;

        return view('backend.corral.shop.orders', ['status' => $status,
            'orders' => ShopOrder::with(['customer', 'placedBy'])->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate(10)->withQueryString()]);
    }

    /** Shop Sales: units and dollars per product for a month (or the last 12 months), from orders that weren't canceled. */
    public function sales(Request $request): View
    {
        $months = collect(range(0, 11))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'));
        $month = $months->contains($request->query('month')) ? $request->query('month') : null;
        $from = $month ? Carbon::parse($month.'-01')->startOfMonth() : now()->startOfMonth()->subMonths(11);
        $to = $month ? $from->copy()->endOfMonth() : now();
        $orders = ShopOrder::where('status', '!=', 'Canceled')->whereBetween('created_at', [$from, $to])->get(['id', 'items', 'total', 'discount', 'promo_discount', 'created_at']);
        $products = ShopProduct::get()->keyBy('sku');
        $rows = $orders->flatMap(fn ($o) => collect($o->items)->map(fn ($i) => $i + ['order' => $o->id]))->groupBy('sku')->map(fn ($l, $sku) => [
            'product' => $products->get($sku), 'sku' => $sku, 'name' => $l->first()['name'], 'qty' => (int) $l->sum('qty'), 'orders' => $l->pluck('order')->unique()->count(),
            'sales' => round($l->where('monthly', false)->sum('line'), 2), 'monthly' => round($l->where('monthly', true)->sum('line'), 2),
        ])->sortByDesc('qty')->values();
        $page = max(1, $request->integer('page', 1));

        return view('backend.corral.shop.sales', ['months' => $months, 'month' => $month, 'totals' => [
            'orders' => $orders->count(), 'units' => (int) $rows->sum('qty'), 'sales' => round($rows->sum('sales'), 2), 'discount' => round((float) $orders->sum('discount') + (float) $orders->sum('promo_discount'), 2), 'monthly' => round($rows->sum('monthly'), 2)],
            'rows' => new LengthAwarePaginator($rows->forPage($page, 10)->values(), $rows->count(), 10, $page, ['path' => route('corral.shop.sales'), 'query' => $request->except('page')])]);
    }

    public function bundles(): View
    {
        return view('backend.corral.shop.bundles', ['bundles' => ShopBundle::orderByDesc('active')->orderBy('name')->paginate(10), 'products' => ShopProduct::get()->keyBy('sku')]);
    }

    public function bundleForm(?ShopBundle $bundle = null): View
    {
        return view('backend.corral.shop.bundle-form', ['b' => $bundle ?? new ShopBundle(['active' => true, 'skus' => []]),
            'products' => ShopProduct::orderBy('position')->orderBy('id')->get()]);
    }

    public function saveBundle(Request $request, ?ShopBundle $bundle = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'skus' => ['required', 'array', 'min:2', 'max:6'], 'skus.*' => [Rule::in(ShopProduct::pluck('sku')->all())],
            'savings' => ['required', 'numeric', 'min:0.01', 'max:10000'],
        ], ['skus.min' => 'Pick at least 2 products for a bundle.', 'skus.required' => 'Pick at least 2 products for a bundle.']);
        $price = ShopProduct::whereIn('sku', $data['skus'])->get()->sum(fn ($p) => isset(Cart::PROTECTION[$p->sku]) ? 0 : $p->price);
        if ($data['savings'] >= $price) {
            return back()->withInput()->withErrors(['savings' => 'The savings have to be less than the bundle\'s one-time price ($'.number_format($price, 2).').']);
        }
        $data['skus'] = array_values($data['skus']);
        $data['active'] = $request->boolean('active');
        $bundle = $bundle ? tap($bundle)->update($data) : ShopBundle::create($data);

        return redirect()->route('corral.shop.bundles')->with('status', 'Bundle "'.$bundle->name.'" saved.'.($bundle->active ? ' It comes off in the cart when every item is in it.' : ' It\'s turned off.'));
    }

    public function order(ShopOrder $order): View
    {
        return view('backend.corral.shop.order', ['o' => $order->load(['customer', 'method', 'placedBy'])]);
    }

    public function updateOrder(Request $request, ShopOrder $order): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['Placed', 'Shipped', 'Delivered', 'Canceled'])]]);
        $order->update($data + match ($data['status']) {
            'Shipped' => ['shipped_at' => $order->shipped_at ?? now()],
            'Delivered' => ['delivered_at' => $order->delivered_at ?? now(), 'shipped_at' => $order->shipped_at ?? now()],
            default => [],
        });
        $order->customer?->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Shop', 'action' => 'Shop Order', 'priority' => 'Low',
            'body' => 'Shop order '.$order->number.' marked '.$data['status'].'.']);

        return back()->with('status', 'Order '.$order->number.' is '.$data['status'].'.');
    }

    /** Order for a customer on the phone: pick products like the website Shop, then check out as they would. */
    public function orderForm(Request $request, Customer $customer): View
    {
        $items = collect((array) $request->old('qty', $request->query('sku') ? [strtoupper((string) $request->query('sku')) => 1] : []))->map(fn ($q) => (int) $q)->filter()->all();

        return view('backend.corral.shop.new-order', ['c' => $customer, 'cats' => config('shop.categories'), 'qty' => $items,
            'products' => ShopProduct::where('active', true)->orderBy('position')->get()->groupBy('cat'),
            'methods' => PaymentMethod::where('customer_id', $customer->id)->whereNull('removed_at')->orderByDesc('autopay')->get()]);
    }

    /** Put the picked items in the customer's account cart and text (or email) them the link to finish in My Account. */
    public function cartLink(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['qty' => ['required', 'array'], 'qty.*' => ['nullable', 'integer', 'min:0', 'max:10']]);
        $items = collect($data['qty'])->map(fn ($q) => (int) $q)->filter()->mapWithKeys(fn ($q, $sku) => [strtoupper($sku) => isset(Cart::PROTECTION[strtoupper($sku)]) ? 1 : min(10, $q)])->all();
        $summary = Cart::summarize($items, $customer);
        if ($summary['lines']->isEmpty()) {
            return back()->withInput()->withErrors(['qty' => 'Pick at least one product.']);
        }
        if ($summary['unavailable']->isNotEmpty() || $summary['over_limit']->isNotEmpty()) {
            return back()->withInput()->withErrors(['qty' => $summary['over_limit']->implode(' ') ?: $summary['unavailable']->pluck('name')->implode(', ').' is out of stock.']);
        }
        $textable = CustomerReminders::textable($customer);
        if (! $textable && ! $customer->email) {
            return back()->withInput()->withErrors(['qty' => 'The account has no mobile number or email to send the link to.']);
        }
        Cart::fillFor($customer, $summary['lines']->pluck('qty', 'sku')->all(), $request->user());
        $text = CustomerText::get($customer, 'shop_cart_link', ['count' => $summary['count'], 'url' => route('shop.cart')]);
        $said = (new AccountActions($customer, $request->user()))->alert($textable ? 'SMS' : 'Email', 'Shop cart link', $text);
        $customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Shop', 'action' => 'Shop Cart Link', 'priority' => 'Low',
            'body' => 'Filled the customer\'s Shop cart ('.$summary['lines']->map(fn ($l) => $l['qty'].'× '.$l['name'])->implode(', ').') and sent the link by '.($textable ? 'text' : 'email').'.']);

        return redirect()->route('corral.customers.show', $customer)->with('status', 'Cart filled with '.$summary['count'].' '.Str::plural('item', $summary['count']).'. '.$said);
    }

    public function placeOrder(Request $request, Customer $customer): RedirectResponse
    {
        $methods = PaymentMethod::where('customer_id', $customer->id)->whereNull('removed_at')->pluck('id')->all();
        $data = $request->validate([
            'qty' => ['required', 'array'], 'qty.*' => ['nullable', 'integer', 'min:0', 'max:10'],
            'pay_with' => ['required', Rule::in(['card', 'bill'])],
            'method' => ['nullable', 'required_if:pay_with,card', Rule::in($methods)],
            'ship' => ['required', Rule::in(['service', 'other'])],
            'street' => ['nullable', 'required_if:ship,other', 'string', 'max:120'],
            'city' => ['nullable', 'required_if:ship,other', 'string', 'max:60'],
            'zip' => ['nullable', 'required_if:ship,other', 'digits:5'],
            'agree' => ['accepted'],
        ], ['agree.accepted' => 'Read the order terms to the customer and check that they agreed.', 'method.required_if' => 'Pick the card to pay with.']);
        $items = collect($data['qty'])->map(fn ($q) => (int) $q)->filter()->mapWithKeys(fn ($q, $sku) => [strtoupper($sku) => isset(Cart::PROTECTION[strtoupper($sku)]) ? 1 : min(10, $q)])->all();
        $summary = Cart::summarize($items, $customer);
        if ($summary['lines']->isEmpty()) {
            return back()->withInput()->withErrors(['qty' => 'Pick at least one product.']);
        }
        if ($summary['over_limit']->isNotEmpty()) {
            return back()->withInput()->withErrors(['qty' => $summary['over_limit']->implode(' ')]);
        }
        if ($summary['unavailable']->isNotEmpty()) {
            return back()->withInput()->withErrors(['qty' => $summary['unavailable']->pluck('name')->implode(', ').' is out of stock.']);
        }
        $order = ShopCheckout::place($customer, $summary, ['pay_with' => $data['pay_with'], 'method' => $data['method'] ?? null, 'ship_to' => ShopCheckout::shipTo($customer, $data)], $request->user());

        return redirect()->route('corral.shop.orders.show', $order)->with('status', 'Order '.$order->number.' placed for '.$customer->name.'.');
    }

    public function invoice(ShopOrder $order): Response
    {
        return response(ShopInvoicePdf::make($order), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="invoice-'.$order->number.'.pdf"']);
    }
}
