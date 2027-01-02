@extends('backend.layouts.app')

@section('crumb', $b->exists ? 'Bundles › Bundle #'.$b->id : 'Bundles › New Bundle')

{{-- Add or edit a bundle: its products and how much less they cost together. --}}
@section('content')
    @include('backend.partials.page-head', ['title' => $b->exists ? 'Edit '.$b->name : 'New Bundle', 'sub' => 'The savings come off once for each full set of these products in a cart.',
        'actions' => '<a class="btn ghost btn-back" href="'.route('corral.shop.bundles').'">Back</a>'])

    <form method="post" action="{{ $b->exists ? route('corral.shop.bundles.update', $b) : route('corral.shop.bundles.store') }}" class="panel">@csrf @if ($b->exists) @method('put') @endif
        <div class="panel-body form-grid" style="grid-template-columns:1fr">
            <label for="name">Name</label><input id="name" name="name" required maxlength="80" value="{{ old('name', $b->name) }}" placeholder="e.g. Thermostat + Surge Protection">
            <label for="skus">Products</label>
            @include('backend.partials.multiselect', ['id' => 'skus', 'name' => 'skus[]', 'label' => 'Products in this bundle', 'placeholder' => 'Pick 2 or more',
                'options' => $products->mapWithKeys(fn ($p) => [$p->sku => $p->sku.' · '.$p->name.(isset(\App\Services\Cart::PROTECTION[$p->sku]) ? ' ($'.number_format($p->price / 12, 2).'/mo)' : ' ($'.number_format($p->price, 2).')')])->all(),
                'selected' => array_values((array) old('skus', $b->skus ?? []))])
            <label for="savings">Savings ($)</label><input id="savings" type="number" step="0.01" min="0.01" name="savings" required value="{{ old('savings', $b->savings) }}">
            <label for="active">Status</label><label class="check"><input type="hidden" name="active" value="0"><input id="active" type="checkbox" name="active" value="1" @checked(old('active', $b->active))> On</label>
        </div>
        <div class="panel-body"><button class="btn cyan">{{ $b->exists ? 'Save Bundle' : 'Add Bundle' }}</button></div>
    </form>
@endsection
