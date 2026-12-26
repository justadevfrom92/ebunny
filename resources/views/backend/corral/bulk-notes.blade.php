@extends('backend.layouts.app')

@section('crumb', 'Bulk Notes')

{{-- One note on many accounts from a pasted list of account numbers: check first, then add --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Bulk Notes', 'sub' => 'Paste account numbers (one per line, or separated by commas), write the note once, and check the list before it\'s added. Up to 500 accounts at a time.'])

    @php $d = $data ?? []; @endphp
    <form method="post" action="{{ route('corral.bulk-notes.store') }}" class="panel">@csrf
        <div class="panel-head"><h2>{{ $preview ? '2. Add the Note' : '1. The Accounts and the Note' }}</h2></div>
        <div class="panel-body form-stack">
            <div class="field"><label for="bn-accounts">Account Numbers</label><textarea id="bn-accounts" name="accounts" rows="6" required placeholder="1219000000&#10;1219001373">{{ old('accounts', $d['accounts'] ?? '') }}</textarea>@error('accounts')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            @if ($templates->isNotEmpty())
                <div class="field"><label for="bn-template">Start From a Saved Note</label><select id="bn-template" data-fill-note><option value="">—</option>
                    @foreach ($templates as $t)<option value="{{ $t->id }}" data-body="{{ $t->body }}" data-category="{{ $t->category }}">{{ $t->name }}</option>@endforeach</select></div>
            @endif
            <div class="field"><label for="bn-category">Category</label><select id="bn-category" name="category" required>@foreach (config('corral.note_categories') as $k => $l)<option value="{{ $k }}" @selected(old('category', $d['category'] ?? 'Account') === $k)>{{ $k }}</option>@endforeach</select></div>
            <div class="field"><label for="bn-body">Note</label><textarea id="bn-body" name="body" rows="4" maxlength="2000" required>{{ old('body', $d['body'] ?? '') }}</textarea>@error('body')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <label class="check"><input type="checkbox" name="pin" value="1" @checked(old('pin', $d['pin'] ?? false))> Pin it to the top of each account</label>

            @if ($preview)
                <input type="hidden" name="confirm" value="1">
                <div class="alert {{ $preview['found']->isEmpty() ? 'bad' : 'info' }}">
                    <b>{{ $preview['found']->count() }} {{ Str::plural('account', $preview['found']->count()) }} found.</b>
                    @if ($preview['missing'])Not found ({{ count($preview['missing']) }}): <span class="mono">{{ implode(', ', array_slice($preview['missing'], 0, 30)) }}{{ count($preview['missing']) > 30 ? '…' : '' }}</span>@endif
                </div>
                @if ($preview['found']->isNotEmpty())
                    <div class="table-wrap"><table data-page="10"><thead><tr><th>Account #</th><th>Name</th></tr></thead><tbody>
                        @foreach ($preview['found'] as $c)<tr><td>@include('backend.partials.account-link', ['c' => $c])</td><td>{{ $c->name }}</td></tr>@endforeach
                    </tbody></table></div>
                    <div class="actions"><button class="btn cyan">Add Note to {{ $preview['found']->count() }} {{ Str::plural('Account', $preview['found']->count()) }}</button><a class="btn ghost" href="{{ route('corral.bulk-notes') }}">Start Over</a></div>
                @endif
            @else
                <button class="btn">Check Accounts</button>
            @endif
        </div>
    </form>
    <script>(function () { var s = document.querySelector('[data-fill-note]'); if (!s) return; s.addEventListener('change', function () { var o = s.options[s.selectedIndex]; if (!o.value) return;
        document.getElementById('bn-body').value = o.dataset.body; if (o.dataset.category) { var c = document.getElementById('bn-category'); for (var i = 0; i < c.options.length; i++) if (c.options[i].value === o.dataset.category) c.selectedIndex = i; } }); })();</script>
@endsection
