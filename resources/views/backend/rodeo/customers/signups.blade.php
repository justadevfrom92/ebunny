@extends('backend.layouts.app')

@section('crumb', 'Unfinished Sign-Ups')

{{-- Website sign-ups that stopped partway (kept once they reach the review step, or when they choose to finish later) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Unfinished Sign-Ups', 'sub' => 'People who started signing up on the website and stopped. '.config('corral.signup_follow_up_hours').' hours later they get one email with a link to pick up where they left off.'])

    <div class="grid-3 stat-row">
        <div class="stat"><span>Kept (30 Days)</span><strong>{{ number_format($stats['started']) }}</strong><small>reached the review step or saved to finish later</small></div>
        <div class="stat"><span>Followed Up</span><strong>{{ number_format($stats['followed']) }}</strong><small>got the email</small></div>
        <div class="stat"><span>Came Back</span><strong>{{ number_format($stats['back']) }}</strong><small>{{ $stats['followed'] ? round(100 * $stats['back'] / $stats['followed']) : 0 }}% finished after the email</small></div>
    </div>

    <div class="panel"><div class="panel-head"><h2>Sign-Ups</h2><span class="muted">{{ number_format($items->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Sign-Up #</th><th>Started</th><th>Name</th><th>Email</th><th>Got To</th><th>Follow-Up Email</th><th>Finished</th></tr></thead>
        <tbody>@forelse ($items as $s)
            <tr><td class="nowrap"><b>#{{ $s->id }}</b></td><td class="nowrap">{{ $s->created_at->format('n/j/Y g:i A') }}</td><td>{{ $s->name() }}</td><td class="wrap">{{ $s->email }}</td>
                <td>{{ \App\Models\Signup::STEPS[$s->step] ?? ucfirst($s->step) }}</td>
                <td class="nowrap">{{ $s->followed_up_at?->format('n/j/Y g:i A') ?? ($s->customer_id ? '—' : 'Not yet') }}</td>
                <td>@if ($s->customer)@include('backend.partials.account-link', ['c' => $s->customer])@else — @endif</td></tr>
        @empty <tr><td colspan="7" class="empty">No sign-ups kept yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    </div>
@endsection
