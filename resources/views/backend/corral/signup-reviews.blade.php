@extends('backend.layouts.app')

@section('crumb', 'Sign-up Review')

{{-- Sign-ups held because they share a card, phone or device with other recent sign-ups --}}
@section('content')
    @php $cfg = config('corral.signup_check'); $lead = auth()->user()->isLead(); @endphp
    @include('backend.partials.page-head', ['title' => 'Sign-up Review', 'sub' => 'New orders that share a phone number, device (IP address) or card with at least '.$cfg['min_others'].' other sign-ups from the last '.$cfg['days'].' days. Held orders don\'t go to the utility until a Lead decides.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    <form method="get" class="filters">
        <label>Show <select name="status" data-autosubmit>@foreach (\App\Models\SignupReview::STATUSES as $k => [$l])<option value="{{ $k }}" @selected($status === $k)>{{ $l }} ({{ $counts[$k] ?? 0 }})</option>@endforeach</select></label>
    </form>

    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Review #</th><th>Held</th><th>Account #</th><th>Customer</th><th>Why</th><th>{{ $status === 'open' ? ($lead ? 'Decide' : 'Status') : 'Decided' }}</th></tr></thead>
        <tbody>@forelse ($reviews as $r)
            <tr><td class="nowrap"><b>#{{ $r->id }}</b></td><td class="nowrap">{{ $r->created_at->format('n/j/Y g:i A') }}</td><td class="nowrap">@include('backend.partials.account-link', ['c' => $r->customer])</td>
                <td>{{ $r->customer?->name }}<div class="help">{{ $r->customer?->status }}</div></td>
                <td class="wrap">@foreach ($r->reasons as $why)<div>{{ $why }}</div>@endforeach</td>
                <td>@if ($r->status === 'open' && $lead)
                    <form method="post" action="{{ route('corral.signup-reviews.decide', $r) }}" class="review-form">@csrf
                        <select name="decision" aria-label="Decision for {{ $r->customer?->account }}"><option value="cleared">OK to send</option><option value="stopped">Don't send (fraud)</option></select>
                        <input name="note" required maxlength="300" placeholder="What you checked" aria-label="What you checked"><button class="btn sm">Save</button></form>
                    @elseif ($r->status === 'open')@include('backend.partials.pill', ['text' => 'Held: a Lead decides', 'tone' => 'warn'])
                    @else @include('backend.partials.pill', ['text' => \App\Models\SignupReview::STATUSES[$r->status][0], 'tone' => \App\Models\SignupReview::STATUSES[$r->status][1]])<div class="help">{{ $r->reviewer?->name }} · {{ $r->reviewed_at?->format('n/j/Y') }} · {{ $r->note }}</div>@endif</td></tr>
        @empty <tr><td colspan="6" class="empty">No sign-ups here.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $reviews])</div>
@endsection
