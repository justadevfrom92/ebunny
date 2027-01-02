@extends('backend.layouts.app')

@section('crumb', 'Bundles')

{{-- Corral → Bundles: products sold together for less. The savings come off in the cart when every item is in it. --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Bundles', 'sub' => 'Products sold together for less. When a cart has every item in a bundle, its savings come off the order (in the website cart, My Account checkout and orders placed by phone).',
        'actions' => '<a class="btn cyan" href="'.route('corral.shop.bundles.create').'">New Bundle</a>'])

    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>ID</th><th>Bundle</th><th>Products</th><th class="num">Savings</th><th>Status</th></tr></thead>
        <tbody>@forelse ($bundles as $b)
            @php $u = route('corral.shop.bundles.edit', $b); @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $b->id }}</b></a></td><td>{{ $b->name }}</td>
                <td class="wrap">{{ collect($b->skus)->map(fn ($s) => $products->get($s)?->name ?? $s)->implode(' + ') }}</td>
                <td class="num">${{ number_format($b->savings, 2) }}</td>
                <td>@include('backend.partials.pill', ['text' => $b->active ? 'On' : 'Off', 'tone' => $b->active ? 'ok' : 'muted'])</td></tr>
        @empty <tr><td colspan="5" class="empty">No bundles yet.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $bundles])</div>
@endsection
