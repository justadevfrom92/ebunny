@extends('backend.layouts.app')

@section('crumb', 'Plan #'.$plan->id.' · '.$market->short)

{{-- Enter the prices printed on this plan's EFL for one utility area --}}
@section('content')
    @include('backend.partials.page-head', ['title' => $plan->name.' EFL · '.$market->short, 'sub' => 'Type the average prices exactly as the EFL prints them. They are checked against the live rates every morning.'])
    <form method="post" action="{{ route('astro.efl.update', [$plan, $market]) }}" class="panel">@csrf @method('put')
        <div class="panel-body">
            <div class="grid-4">
                @foreach (\App\Support\EflCheck::KWH as $k)
                    <div class="field"><label for="e{{ $k }}">{{ number_format($k) }} kWh (¢ per kWh)</label><input id="e{{ $k }}" name="kwh{{ $k }}" type="number" step="0.1" min="0.1" max="200" required value="{{ old('kwh'.$k, $printed?->{'kwh'.$k}) }}">
                        <div class="help">Live rates: {{ number_format($live[$k], 1) }}¢</div>@error('kwh'.$k)<div class="help bad-text">{{ $message }}</div>@enderror</div>
                @endforeach
                <div class="field"><label for="e-date">EFL Version Date</label><input id="e-date" name="effective_on" type="date" required value="{{ old('effective_on', $printed?->effective_on?->toDateString() ?? today()->toDateString()) }}">@error('effective_on')<div class="help bad-text">{{ $message }}</div>@enderror</div>
            </div>
            @if ($printed)<p class="help" style="margin-top:12px">Last entered {{ $printed->updated_at->format('n/j/Y') }} by {{ $printed->user?->name ?? '—' }}.</p>@endif
            <div style="margin-top:16px"><button class="btn cyan">Save EFL Prices</button></div>
        </div>
    </form>
@endsection
