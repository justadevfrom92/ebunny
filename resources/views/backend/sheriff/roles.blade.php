@extends('backend.layouts.app')

@section('content')
    <form method="post" action="{{ route('sheriff.roles.update') }}" style="display:flex;flex-direction:column;gap:20px">
        @csrf @method('put')
        @include('backend.partials.page-head', ['title' => 'Roles', 'sub' => 'Which apps and rights each role has, whether its people must use two-step sign-in, the most they can credit or adjust without a Lead (empty: $'.number_format(config('corral.lead_approval_over'), 0).'), and how many minutes with no activity before they are signed out (empty: '.config('admin.idle_minutes').'). Administrator always has every app.', 'actions' => '<button class="btn cyan">Save Roles</button>'])
        <div class="panel"><div class="table-wrap"><table>
            <thead><tr><th>Role</th><th class="num">Users</th><th style="text-align:center">Two-Step Required</th><th style="text-align:center">Read-Only</th><th>Credit Limit ($)</th><th>Idle Sign-Out (min)</th>@foreach ($perms as $label)<th style="text-align:center">{{ $label }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($roles as $role)
                <tr><td><b>{{ $role->name }}</b></td><td class="num">{{ $role->users_count }}</td>
                    <td style="text-align:center"><input type="checkbox" name="two_step[{{ $role->id }}]" value="1" @checked($role->require_two_step) aria-label="{{ $role->name }}: two-step sign-in required"></td>
                    <td style="text-align:center"><input type="checkbox" name="read_only[{{ $role->id }}]" value="1" @checked($role->read_only) @disabled($role->isAdministrator()) aria-label="{{ $role->name }}: read-only"></td>
                    <td><input type="number" name="credit_limit[{{ $role->id }}]" min="0" max="100000" step="1" value="{{ $role->credit_limit !== null ? (float) $role->credit_limit : '' }}" placeholder="{{ number_format(config('corral.lead_approval_over'), 0) }}" style="width:10ch" aria-label="{{ $role->name }}: credit limit"></td>
                    <td><input type="number" name="idle_minutes[{{ $role->id }}]" min="5" max="720" step="1" value="{{ $role->idle_minutes }}" placeholder="{{ config('admin.idle_minutes') }}" style="width:8ch" aria-label="{{ $role->name }}: minutes idle before sign-out"></td>
                    @foreach ($perms as $key => $label)
                        <td style="text-align:center"><input type="checkbox" name="perms[{{ $role->id }}][]" value="{{ $key }}" @checked(in_array($key, $role->perms)) @disabled($role->isAdministrator()) aria-label="{{ $role->name }}: {{ $label }}"></td>
                    @endforeach</tr>
            @endforeach</tbody>
        </table></div></div>
    </form>
@endsection
