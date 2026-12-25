@extends('backend.layouts.app')

@section('crumb', 'SMS Replies')

{{-- Saved texts staff pick in Send a Text. Picking one puts the text in the message box to edit before sending. --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'SMS Replies', 'sub' => 'Saved texts for answers you send often. In Send a Text, pick one and its text goes into the message box, where you can change it before sending. {first_name}, {name} and {account} fill in from the account.'])

    <div class="grid-2-1" style="align-items:start">
        <div class="panel"><div class="panel-head"><h2>Saved Replies</h2><span class="muted">{{ $replies->total() }}</span></div><div class="table-wrap"><table>
            <thead><tr><th>Reply #</th><th>Name</th><th>Text</th><th>Status</th></tr></thead>
            <tbody>@forelse ($replies as $r)
                @php $u = route('corral.sms-replies', ['edit' => $r->id]); @endphp
                <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $r->id }}</b></a></td><td><b>{{ $r->name }}</b></td><td class="wrap">{{ $r->body }}</td>
                    <td>@include('backend.partials.pill', ['text' => $r->active ? 'Active' : 'Off', 'tone' => $r->active ? 'ok' : ''])</td></tr>
            @empty <tr><td colspan="4" class="empty">No saved replies yet.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $replies])
        </div>

        <div class="panel"><div class="panel-head"><h2>{{ $edit ? 'Edit Reply #'.$edit->id : 'New Reply' }}</h2></div>
            <form method="post" action="{{ $edit ? route('corral.sms-replies.update', $edit) : route('corral.sms-replies.store') }}" class="panel-body" style="display:flex;flex-direction:column;gap:10px">@csrf @if ($edit) @method('put') @endif
                <div class="field"><label for="name">Name</label><input id="name" name="name" maxlength="60" required value="{{ old('name', $edit?->name) }}" placeholder="Payment received"></div>
                <div class="field"><label for="body">Text</label><textarea id="body" name="body" maxlength="480" required style="min-height:110px;font-family:inherit">{{ old('body', $edit?->body) }}</textarea></div>
                <div class="field"><label for="body_es">Text, Spanish</label><textarea id="body_es" name="body_es" maxlength="480" style="min-height:90px;font-family:inherit">{{ old('body_es', $edit?->body_es) }}</textarea><div class="help">Filled in instead of the English text when the customer's language is Spanish.</div></div>
                <label class="check"><input type="checkbox" name="active" value="1" @checked(old('active', $edit?->active ?? true))> Active (shows in Send a Text)</label>
                <div class="actions"><button class="btn">{{ $edit ? 'Save Reply' : 'Add Reply' }}</button>@if ($edit)<a class="btn ghost" href="{{ route('corral.sms-replies') }}">Cancel</a>@endif</div>
            </form>
            @if ($edit)
                <form method="post" action="{{ route('corral.sms-replies.destroy', $edit) }}" class="panel-body" style="border-top:1px solid var(--line)" data-confirm="Delete this reply?|“{{ $edit->name }}” is removed from Send a Text.|Delete">@csrf @method('delete')<button class="btn sm red">Delete Reply</button></form>
            @endif
        </div>
    </div>
@endsection
