@extends('backend.layouts.app')

@section('crumb', 'Feature Switches')

{{-- Turn features on or off without a code change --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Feature Switches', 'sub' => 'Turn a feature off if it\'s causing trouble, and back on when it\'s fixed. Every change is in Settings History.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif
    <div class="panel"><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Feature</th><th>App</th><th>Status</th><th>When Off</th><th>Last Change</th>@can('configure')<th>Change</th>@endcan</tr></thead>
        <tbody>@foreach ($features as $key => $f)
            @php $on = ! $f['row'] || $f['row']->on; @endphp
            <tr><td><b>{{ $f['name'] }}</b></td><td>{{ $f['app'] }}</td>
                <td>@include('backend.partials.pill', ['text' => $on ? 'On' : 'Off', 'tone' => $on ? 'ok' : 'bad'])</td>
                <td class="wrap">{{ $f['off'] }}</td>
                <td class="wrap">@if ($f['row']){{ $f['row']->changer?->name ?? 'Someone' }} · {{ $f['row']->updated_at->format('n/j/Y g:i A') }}@if ($f['row']->note)<div class="help">{{ $f['row']->note }}</div>@endif @else <span class="help">Never changed</span>@endif</td>
                @can('configure')<td><form method="post" action="{{ route('sheriff.features.update', $key) }}" class="review-form">@csrf @method('PUT')
                    <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                    @if ($on)<input name="note" maxlength="200" required placeholder="Why turn it off" aria-label="Why turn {{ $f['name'] }} off">@endif
                    <button class="btn sm {{ $on ? 'ghost' : '' }}">{{ $on ? 'Turn Off' : 'Turn On' }}</button></form></td>@endcan</tr>
        @endforeach</tbody>
    </table></div></div>
@endsection
