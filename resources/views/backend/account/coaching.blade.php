@extends('backend.layouts.app')

@section('crumb', 'Staff Coaching')

{{-- Leads: each staff member's coaching notes and new hire checklist --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Staff Coaching', 'sub' => 'Private coaching notes and the new hire checklist for each staff member. Only Leads see this page; staff never see their own notes.'])

    @if ($due->isNotEmpty())
    <div class="panel"><div class="panel-head"><h2>Your Follow-ups Due</h2><span class="muted">{{ $due->count() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Note #</th><th>Due</th><th>Staff</th><th>Note</th></tr></thead>
        <tbody>@foreach ($due as $n)<tr class="click" data-href="{{ route('admin.coaching.show', $n->user_id) }}"><td class="nowrap"><b>#{{ $n->id }}</b></td><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($n->follow_up_on)->format('n/j/Y') }}</td><td>{{ $n->name }}</td><td class="wrap">{{ Str::limit($n->body, 120) }}</td></tr>@endforeach</tbody>
    </table></div></div>
    @endif

    <div class="panel"><div class="panel-head"><h2>Staff</h2><span class="muted">{{ $rows->count() }}</span></div><div class="table-wrap"><table data-page="10">
        <thead><tr><th>Staff #</th><th>Name</th><th>Role</th><th>Hired</th><th>New Hire Checklist</th><th class="num">Coaching Notes</th><th>Last Note</th></tr></thead>
        <tbody>@foreach ($rows as $r)
            <tr @if (! $r['u']->is(auth()->user())) class="click" data-href="{{ route('admin.coaching.show', $r['u']) }}" @endif>
                <td class="nowrap"><b>#{{ $r['u']->id }}</b></td><td>{{ $r['u']->name }} @if ($r['new'])@include('backend.partials.pill', ['text' => 'New hire', 'tone' => 'ok'])@endif</td>
                <td>{{ $r['u']->role?->name }}</td><td class="nowrap">{{ $r['u']->hired_on?->format('n/j/Y') ?? '—' }}</td>
                <td class="nowrap">{{ $r['progress'][0] }} of {{ $r['progress'][1] }} @if ($r['progress'][0] === $r['progress'][1])@include('backend.partials.pill', ['text' => 'Done', 'tone' => 'ok'])@endif</td>
                <td class="num">{{ $r['notes'] }}</td><td class="nowrap">{{ $r['last']?->format('n/j/Y') ?? '—' }}</td></tr>
        @endforeach</tbody>
    </table></div></div>
@endsection
