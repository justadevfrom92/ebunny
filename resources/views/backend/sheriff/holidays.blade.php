@extends('backend.layouts.app')

@section('crumb', 'Holidays')

{{-- Holidays: routine texts wait for the next day (urgent ones still go) and bills due that day are due the next business day --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Holidays', 'sub' => 'On these days routine texts wait until the customer\'s window opens the next day (urgent texts still go), and a bill due that day is due the next business day.'])
    @error('date')<div class="alert bad" role="alert">{{ $message }}</div>@enderror

    @foreach (['upcoming' => 'Upcoming', 'past' => 'Past'] as $key => $title)
    @php $list = $$key; @endphp
    <div class="panel"><div class="panel-head"><h2>{{ $title }}</h2><span class="muted">{{ $list->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Holiday #</th><th>Date</th><th>Name</th><th>Routine Texts</th><th>Due Dates</th><th><span class="sr-only">Remove</span></th></tr></thead>
        <tbody>@forelse ($list as $h)
            <tr><td class="nowrap"><b>#{{ $h->id }}</b></td><td class="nowrap">{{ $h->date->format('D n/j/Y') }}</td><td>{{ $h->name }}</td>
                <td colspan="2"><form method="post" action="{{ route('sheriff.holidays.update', $h) }}" class="actions">@csrf @method('put')
                    <label class="check"><input type="checkbox" name="hold_texts" value="1" @checked($h->hold_texts)> Wait</label>
                    <label class="check"><input type="checkbox" name="move_due_dates" value="1" @checked($h->move_due_dates)> Move to next business day</label>
                    <button class="btn sm ghost">Save</button></form></td>
                <td class="actions"><form method="post" action="{{ route('sheriff.holidays.destroy', $h) }}" data-confirm="Remove {{ $h->name }}?|Texts and due dates go back to normal that day.|Remove">@csrf @method('delete')<button class="btn sm ghost">Remove</button></form></td></tr>
        @empty <tr><td colspan="6" class="empty">None.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $list])
    @if ($key === 'upcoming')
    <form method="post" action="{{ route('sheriff.holidays.store') }}" class="panel-body form-stack" style="border-top:1px solid var(--line)">@csrf
        <h3 style="margin:0">Add a Holiday</h3>
        <div class="field"><label for="h-date">Date</label><input id="h-date" name="date" type="date" required value="{{ old('date') }}"></div>
        <div class="field"><label for="h-name">Name</label><input id="h-name" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. Thanksgiving"></div>
        <label class="check"><input type="checkbox" name="hold_texts" value="1" @checked(old('hold_texts', true))> Routine texts wait until the next day</label>
        <label class="check"><input type="checkbox" name="move_due_dates" value="1" @checked(old('move_due_dates', true))> Bills due this day are due the next business day</label>
        <button class="btn cyan">Add Holiday</button>
    </form>
    @endif
    </div>
    @endforeach
@endsection
