@extends('backend.layouts.app')
@section('crumb', 'Customer #'.$c->id.' › Reason to open')
@section('content')
    @include('backend.partials.page-head', ['title' => 'Why are you opening this account?', 'sub' => 'Customer #'.$c->id.' is flagged '.e(implode(', ', $flags)).'. Your reason is saved in the account\'s view log.'])
    <div class="panel"><div class="panel-body">
        <form method="post" action="{{ route('corral.customers.open-reason.save', $c) }}" class="stack">@csrf
            <div class="field"><label for="why">Reason</label><input id="why" name="why" required maxlength="300" value="{{ old('why') }}" list="why-list" autofocus>
                <datalist id="why-list">@foreach (config('corral.open_reasons') as $r)<option value="{{ $r }}">@endforeach</datalist>
                @error('why')<div class="err">{{ $message }}</div>@enderror</div>
            <div class="actions"><button class="btn cyan">Open Account</button><a class="btn ghost" href="{{ route('corral.customers.index') }}">Back to Customers</a></div>
        </form>
    </div></div>
@endsection
