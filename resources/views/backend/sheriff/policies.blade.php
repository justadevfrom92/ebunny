@extends('backend.layouts.app')

@section('crumb', 'Policy Updates')

{{-- Policy changes staff confirm they've read --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Policy Updates', 'sub' => 'Post a policy change. Everyone it\'s for sees a "Please read" note at the top of every admin page until they open it and confirm. See who has and hasn\'t.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    @can('configure')
    <div class="panel"><div class="panel-head"><h2>Post a Policy Update</h2></div><div class="panel-body">
        <form method="post" action="{{ route('sheriff.policies.store') }}">@csrf
            <div class="field"><label for="pu-title">Title</label><input id="pu-title" name="title" required maxlength="150" value="{{ old('title') }}"></div>
            <div class="field" style="margin-top:12px"><label for="pu-body">What changed</label><textarea id="pu-body" name="body" required maxlength="10000" rows="6">{{ old('body') }}</textarea></div>
            <fieldset class="lang-pick" style="margin-top:12px"><legend>For (none picked = everyone)</legend>
                @foreach ($roles as $id => $name)<label class="check"><input type="checkbox" name="roles[]" value="{{ $id }}" @checked(in_array($id, old('roles', [])))> {{ $name }}</label>@endforeach
            </fieldset>
            <button class="btn" style="margin-top:12px">Post</button>
        </form>
    </div></div>
    @endcan

    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Update #</th><th>Posted</th><th>Title</th><th>For</th><th class="num">Read</th></tr></thead>
        <tbody>@forelse ($rows as $p)
            <tr class="click" data-href="{{ route('sheriff.policies.show', $p) }}"><td class="nowrap"><a href="{{ route('sheriff.policies.show', $p) }}"><b>#{{ $p->id }}</b></a></td>
                <td class="nowrap">{{ $p->created_at->format('n/j/Y') }}<div class="help">{{ $p->creator?->name }}</div></td><td class="wrap"><b>{{ $p->title }}</b></td>
                <td class="wrap">{{ $p->roles ? collect($p->roles)->map(fn ($r) => $roles[$r] ?? '')->filter()->implode(', ') : 'Everyone' }}</td>
                <td class="num">{{ $p->reads_count }} / {{ $p->audience()->count() }}</td></tr>
        @empty<tr><td colspan="5" class="empty">No policy updates yet.</td></tr>@endforelse</tbody>
    </table></div>{{ $rows->links() }}</div>
@endsection
