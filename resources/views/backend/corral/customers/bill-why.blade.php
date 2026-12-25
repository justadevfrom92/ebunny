@extends('backend.layouts.app')

@section('crumb', $c->account.' · Bill #'.$x['bill']->id)

{{-- Why this bill differs from the one before it: what to tell the customer --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Bill #'.$x['bill']->id.': why it changed', 'sub' => e($c->name).' · Account <span class="mono">'.e($c->account).'</span> · billed '.$x['bill']->billed_on->format('n/j/Y'),
        'actions' => '<a class="btn ghost" href="'.route('corral.customers.show', $c).'#bills">Back to Account</a>'])
    <div class="panel"><div class="panel-body">
        <div class="bw-nav">
            @if ($x['prev'])<a href="{{ route('corral.customers.bill-why', [$c, $x['prev']]) }}">← Bill #{{ $x['prev']->id }} ({{ $x['prev']->billed_on->format('n/j/Y') }})</a>@endif
            @if ($next)<a href="{{ route('corral.customers.bill-why', [$c, $next]) }}">Bill #{{ $next->id }} ({{ $next->billed_on->format('n/j/Y') }}) →</a>@endif
        </div>
        @include('partials.bill-why', ['x' => $x])
    </div></div>
@endsection
