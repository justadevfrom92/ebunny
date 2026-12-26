@extends('backend.layouts.app')

@section('crumb', 'Macros')

{{-- Saved ticket replies. On a ticket, "Use a macro" fills the message, then the ticket status and topic. --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Macros', 'sub' => 'Saved ticket replies. On a ticket, pick one under "Reply to the Customer" to fill in the message, what to set the ticket to, and its topic. {first_name}, {account}, {ticket} and {agent} are filled in from the ticket.'])

    <div class="panel"><div class="panel-head"><h2>Macros</h2><span class="muted">{{ $macros->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Macro #</th><th>Name</th><th>Then Set To</th><th>Topic</th><th>Who Sees It</th><th class="num">Used</th><th></th></tr></thead>
        <tbody>@forelse ($macros as $m)
            <tr><td class="nowrap"><b>#{{ $m->id }}</b></td><td><b>{{ $m->name }}</b> @if ($m->body_es)@include('backend.partials.pill', ['text' => 'ES', 'tone' => ''])@endif<div class="help">{{ Str::limit($m->body, 110) }}</div></td>
                <td class="nowrap">{{ ['waiting' => 'Waiting on Customer', 'solved' => 'Solved'][$m->status] ?? 'Leave as is' }}</td>
                <td class="nowrap">{{ $m->topic ? \App\Models\SupportTicket::TOPICS[$m->topic] ?? $m->topic : '—' }}</td>
                <td class="nowrap">{{ $m->shared ? 'Everyone' : 'Only '.($m->user_id === auth()->id() ? 'me' : $m->user?->name) }}</td>
                <td class="num">{{ number_format($m->uses) }}</td>
                <td class="actions">@if ($m->user_id === auth()->id() || ($m->shared && auth()->user()->isLead()))<a class="btn sm ghost" href="{{ route('ranger.macros', ['edit' => $m->id]) }}#macro-form">Edit</a>
                    <form method="post" action="{{ route('ranger.macros.destroy', $m) }}" class="inline" data-confirm="Remove the macro “{{ $m->name }}”?">@csrf @method('delete')<button class="btn sm ghost">Remove</button></form>@endif</td></tr>
        @empty <tr><td colspan="7" class="empty">No macros yet.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $macros])</div>

    <form method="post" action="{{ $edit ? route('ranger.macros.update', $edit) : route('ranger.macros.store') }}" class="panel" id="macro-form">@csrf @if ($edit) @method('put') @endif
        <div class="panel-head"><h2>{{ $edit ? 'Edit Macro #'.$edit->id : 'Add a Macro' }}</h2></div>
        <div class="panel-body form-stack">
            <div class="field"><label for="m-name">Name</label><input id="m-name" name="name" maxlength="80" required value="{{ old('name', $edit?->name) }}" placeholder="e.g. Payment posted"></div>
            <div class="field"><label for="m-body">Message</label><textarea id="m-body" name="body" rows="5" maxlength="5000" required>{{ old('body', $edit?->body) }}</textarea></div>
            <div class="field"><label for="m-body-es">Message in Spanish (optional)</label><textarea id="m-body-es" name="body_es" rows="5" maxlength="5000">{{ old('body_es', $edit?->body_es) }}</textarea>
                <div class="help">Used instead when the customer's language is Spanish.</div></div>
            <div class="field"><label for="m-status">Then Set the Ticket To</label><select id="m-status" name="status"><option value="">Leave as is</option>
                <option value="waiting" @selected(old('status', $edit?->status) === 'waiting')>Waiting on Customer</option><option value="solved" @selected(old('status', $edit?->status) === 'solved')>Solved</option></select></div>
            <div class="field"><label for="m-topic">Topic</label><select id="m-topic" name="topic"><option value="">Leave as is</option>
                @foreach (\App\Models\SupportTicket::TOPICS as $k => $l)<option value="{{ $k }}" @selected(old('topic', $edit?->topic) === $k)>{{ $l }}</option>@endforeach</select></div>
            @if (auth()->user()->isLead())<label class="check"><input type="checkbox" name="shared" value="1" @checked(old('shared', $edit?->shared ?? true))> Everyone on the ticket team can use it</label>@endif
            <div class="actions"><button class="btn cyan">{{ $edit ? 'Save Macro' : 'Add Macro' }}</button>@if ($edit)<a class="btn ghost" href="{{ route('ranger.macros') }}">Cancel</a>@endif</div>
        </div>
    </form>
@endsection
