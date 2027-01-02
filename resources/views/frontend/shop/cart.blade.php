@extends('frontend.layouts.main')
@section('title', 'Your Cart')
@section('heading', 'Your Cart')
@section('main')
<section class="section shop">
  <div class="wrap">
    @if (session('status'))<div class="site-alert ok" role="status">{{ session('status') }}</div>@endif
    @foreach ($cart['over_limit'] as $m)<div class="site-alert error" role="alert">{{ $m }}</div>@endforeach
    @if ($cart['lines']->isEmpty())
      <div class="co-card" style="text-align:center"><h2>Your cart is empty</h2><p>Smart thermostats, EV chargers, protection plans and more.</p><a class="btn" href="{{ route('shop') }}">Go to the Shop</a></div>
    @else
      <div class="cart-grid">
        <div class="co-card">
          <div class="cart-list"><table class="price-table cart-table">
            <thead><tr><th>Item</th><th class="num">Price</th><th>Qty</th><th class="num">Total</th><th><span class="sr-only">Remove</span></th></tr></thead>
            <tbody>@foreach ($cart['lines'] as $l)
              <tr>
                <td><div class="cart-item"><span @class(['cart-thumb', 'shop-img', 'shop-cat-'.$l['cat']])>@include('frontend.shop._icon', ['icon' => $l['icon']])</span>
                  <span><a href="{{ route('shop.show', $l['slug']) }}"><b>{{ $l['name'] }}</b></a><br><small>{{ $l['sku'] }}@if ($l['stars']) · earns {{ number_format($l['stars_total']) }} ★@endif @unless ($l['stock'])· <b class="out">Out of stock</b>@endunless</small></span></div></td>
                <td class="num" data-label="Price">@if ($l['monthly'])${{ number_format($l['line'], 2) }}/mo<br><small>on your bill</small>@else{{ $l['price'] > 0 ? '$'.number_format($l['price'], 2) : 'Free' }}@endif</td>
                <td data-label="Qty">@if ($l['monthly'])1 @else
                  <form method="post" action="{{ route('shop.cart.update', $l['sku']) }}" class="cart-qty">@csrf @method('patch')
                    <label class="sr-only" for="q-{{ $l['sku'] }}">Quantity</label><input id="q-{{ $l['sku'] }}" name="qty" type="number" min="0" max="10" value="{{ $l['qty'] }}" inputmode="numeric" onchange="this.form.requestSubmit()">
                    <button class="link-btn">Update</button></form>@endif</td>
                <td class="num" data-label="Total"><b>{{ $l['monthly'] ? '$'.number_format($l['line'], 2).'/mo' : ($l['line'] > 0 ? '$'.number_format($l['line'], 2) : 'Free') }}</b></td>
                <td class="cart-rm"><form method="post" action="{{ route('shop.cart.remove', $l['sku']) }}">@csrf @method('delete')<button class="link-btn" aria-label="Remove {{ $l['name'] }}">Remove</button></form>
                  <form method="post" action="{{ route('shop.cart.save', $l['sku']) }}">@csrf<button class="link-btn" aria-label="Save {{ $l['name'] }} for later">Save for later</button></form></td>
              </tr>
            @endforeach</tbody>
          </table></div>
          <p style="margin-top:14px"><a href="{{ route('shop') }}">‹ Keep shopping</a></p>
        </div>
        @include('frontend.shop._totals', ['cart' => $cart, 'button' => true])
      </div>
    @endif
    @if ($saved->isNotEmpty())
      <div class="co-card cart-saved" style="margin-top:24px">
        <h2>Saved for later ({{ $saved->count() }})</h2>
        <div class="cart-list"><table class="price-table cart-table">
          <thead><tr><th>Item</th><th class="num">Price</th><th><span class="sr-only">Actions</span></th></tr></thead>
          <tbody>@foreach ($saved as $p)
            <tr>
              <td><div class="cart-item"><span @class(['cart-thumb', 'shop-img', 'shop-cat-'.$p['cat']])>@include('frontend.shop._icon', ['icon' => $p['icon']])</span>
                <span><a href="{{ route('shop.show', $p['slug']) }}"><b>{{ $p['name'] }}</b></a><br><small>{{ $p['sku'] }} @unless ($p['stock'])· <b class="out">Out of stock</b>@endunless</small></span></div></td>
              <td class="num" data-label="Price">{{ isset(\App\Services\Cart::PROTECTION[$p['sku']]) ? '$'.number_format($p['price'] / 12, 2).'/mo' : ($p['price'] > 0 ? '$'.number_format($p['price'], 2) : 'Free') }}</td>
              <td class="cart-rm">@if ($p['stock'])<form method="post" action="{{ route('shop.saved.move', $p['sku']) }}">@csrf<button class="link-btn" aria-label="Move {{ $p['name'] }} to cart">Move to cart</button></form>@endif
                <form method="post" action="{{ route('shop.saved.remove', $p['sku']) }}">@csrf @method('delete')<button class="link-btn" aria-label="Remove {{ $p['name'] }} from Saved for Later">Remove</button></form></td>
            </tr>
          @endforeach</tbody>
        </table></div>
      </div>
    @endif
  </div>
</section>
@endsection
