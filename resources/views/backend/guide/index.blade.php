@extends('backend.layouts.app')

@section('crumb', 'Staff Guide')

{{-- How-tos staff write for each other --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Staff Guide', 'sub' => 'Step-by-step how-tos written by the team. Found a better way? Add one, or change one you wrote.',
        'actions' => '<a class="btn cyan" href="'.route('admin.guide.create').'">New How-To</a>'])
    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field grow"><label for="g-q">Search</label><input id="g-q" name="q" value="{{ $f['q'] ?? '' }}" placeholder="e.g. refund, arrangement, ticket"></div>
        <div class="field"><label for="g-topic">Topic</label><select id="g-topic" name="topic"><option value="">All topics</option>@foreach (\App\Models\GuideArticle::TOPICS as $t)<option @selected(($f['topic'] ?? '') === $t)>{{ $t }}</option>@endforeach</select></div>
        <div class="field" style="align-self:end"><button class="btn">Search</button>@if (array_filter($f))<a class="btn ghost" href="{{ route('admin.guide') }}">Clear</a>@endif</div>
    </div></form>
    <div class="panel"><div class="panel-head"><h2>How-Tos</h2><span class="muted">{{ number_format($articles->total()) }}</span></div>
        <div class="table-wrap"><table>
            <thead><tr><th>ID</th><th>How To</th><th>Topic</th><th class="num">Steps</th><th>Written By</th><th>Updated</th><th class="num">Views</th></tr></thead>
            <tbody>@forelse ($articles as $a)
                @php $u = route('admin.guide.show', $a); @endphp
                <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $a->id }}</b></a></td>
                    <td class="wrap"><b>{{ $a->title }}</b>@if ($a->summary)<div class="help">{{ \Illuminate\Support\Str::limit($a->summary, 110) }}</div>@endif</td>
                    <td>{{ $a->topic }}</td><td class="num">{{ count($a->steps) }}</td><td>{{ $a->author?->name ?? '—' }}</td>
                    <td class="nowrap">{{ $a->updated_at->format('n/j/Y') }}@if ($a->editor && $a->updated_by !== $a->author_id)<div class="help">by {{ $a->editor->name }}</div>@endif</td>
                    <td class="num">{{ number_format($a->views) }}</td></tr>
            @empty <tr><td colspan="7" class="empty">No how-tos match.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $articles])
    </div>
@endsection
