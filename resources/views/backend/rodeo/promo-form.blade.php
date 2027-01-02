@extends('backend.layouts.app')

@section('crumb', $promo->exists ? 'Edit '.$promo->code : 'New Promo Code')

@section('content')
    @include('backend.partials.page-head', ['title' => $promo->exists ? 'Edit Promo Code '.$promo->code : 'New Promo Code', 'sub' => 'A bill credit on sign-ups (with ?promo= on a sign-up link), or money off at Shop checkout.'])
    <form method="post" action="{{ route('caboose.promos.save') }}" class="panel simple-form">@csrf
        <div class="panel-body form-grid">
            <label for="code">Code</label>@if ($promo->exists)<div><input value="{{ $promo->code }}" disabled style="max-width:16ch"><input type="hidden" name="code" value="{{ $promo->code }}"></div>@else<input id="code" name="code" required value="{{ old('code') }}" placeholder="e.g. FALL25" style="max-width:16ch;text-transform:uppercase">@endif
            <label for="description">Description</label><input id="description" name="description" required maxlength="150" value="{{ old('description', $promo->description) }}">
            <label for="applies_to">Used on</label><select id="applies_to" name="applies_to" style="max-width:24ch">@foreach (['signup' => 'Sign-ups (bill credit)', 'shop' => 'Shop checkout'] as $k => $v)<option value="{{ $k }}" @selected(old('applies_to', $promo->applies_to ?? 'signup') === $k)>{{ $v }}</option>@endforeach</select>
            <label for="credit">Amount ($)</label><div><input id="credit" name="credit" type="number" step="0.01" min="0" max="1000" value="{{ old('credit', $promo->credit) }}" style="max-width:12ch"><div class="help">Sign-ups: the bill credit. Shop: dollars off the items.</div>@error('credit')<div class="err">{{ $message }}</div>@enderror</div>
            <label for="percent_off" class="promo-shop">Percent off (%)</label><div class="promo-shop"><input id="percent_off" name="percent_off" type="number" step="0.01" min="1" max="100" value="{{ old('percent_off', $promo->percent_off) }}" style="max-width:12ch"><div class="help">Shop only, in place of a dollar amount.</div>@error('percent_off')<div class="err">{{ $message }}</div>@enderror</div>
            <label for="starts_on">Starts</label><input id="starts_on" name="starts_on" type="date" value="{{ old('starts_on', $promo->starts_on?->toDateString()) }}" style="max-width:20ch">
            <label for="ends_on">Ends</label><input id="ends_on" name="ends_on" type="date" value="{{ old('ends_on', $promo->ends_on?->toDateString()) }}" style="max-width:20ch">
            <label for="max_uses">Most uses</label><div><input id="max_uses" name="max_uses" type="number" min="1" max="1000000" value="{{ old('max_uses', $promo->max_uses) }}" style="max-width:12ch"><div class="help">Orders that can use it. Empty for no limit.@if ($promo->exists) Used {{ number_format($promo->uses()) }} times so far.@endif</div></div>
            <span></span><div><label class="check"><input type="hidden" name="new_customers_only" value="0"><input type="checkbox" name="new_customers_only" value="1" @checked(old('new_customers_only', $promo->new_customers_only))> New customers only</label><div class="help">Sign-ups: no earlier account with the same email, phone or ESIID. Shop: the account's first Shop order.</div></div>
            <span></span><label class="check"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked(old('active', $promo->active ?? true))> Active</label>
        </div>
        <div class="panel-body actions"><button class="btn cyan">{{ $promo->exists ? 'Save Promo Code' : 'Add Promo Code' }}</button><a class="btn ghost" href="{{ route('caboose.channels') }}">Cancel</a></div>
    </form>
    <script>
    (function () {
        var s = document.getElementById('applies_to');
        function sync() { document.querySelectorAll('.promo-shop').forEach(function (e) { e.hidden = s.value !== 'shop'; }); if (s.value !== 'shop') document.getElementById('percent_off').value = ''; }
        s.addEventListener('change', sync); sync();
    })();
    </script>
@endsection
