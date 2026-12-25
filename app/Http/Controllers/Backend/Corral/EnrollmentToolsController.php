<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\EsiidHold;
use App\Models\MeterPhoto;
use App\Models\MeterRead;
use App\Models\WorkItem;
use App\Support\EsiidConflicts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Corral → ESIID Conflicts (switch holds and ESIIDs on two accounts) and Corral → Meter Photos */
class EnrollmentToolsController extends Controller
{
    public function conflicts(Request $request): View
    {
        $all = EsiidConflicts::all();
        $page = max(1, (int) $request->query('page', 1));

        return view('backend.corral.esiid-conflicts', [
            'rows' => new LengthAwarePaginator($all->forPage($page, 10)->values(), $all->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'counts' => ['hold' => $all->where('kind', 'hold')->count(), 'shared' => $all->where('kind', 'shared')->count()],
            'holds' => EsiidHold::with('creator')->active()->latest('placed_on')->paginate(10, ['*'], 'holds')->withQueryString()]);
    }

    public function storeHold(Request $request): RedirectResponse
    {
        $in = $request->validate(['esiid' => ['required', 'string', 'max:40', 'regex:/^[0-9A-Za-z]+$/'], 'reason' => ['required', 'string', 'max:200'], 'placed_on' => ['required', 'date', 'before_or_equal:today']],
            ['esiid.regex' => 'An ESIID is letters and numbers only.']);
        EsiidHold::create($in + ['created_by' => $request->user()->id]);

        return redirect()->route('corral.esiid-conflicts')->with('status', 'Switch hold on ESIID '.$in['esiid'].' saved.');
    }

    public function releaseHold(Request $request, EsiidHold $hold): RedirectResponse
    {
        $hold->update(['released_on' => today(), 'released_by' => $request->user()->id]);

        return redirect()->route('corral.esiid-conflicts')->with('status', 'Switch hold on ESIID '.$hold->esiid.' released.');
    }

    public function photos(Request $request): View
    {
        $status = in_array($request->query('status'), ['new', 'matches', 're-read', 'unreadable', 'all'], true) ? $request->query('status') : 'new';

        return view('backend.corral.meter-photos', ['status' => $status, 'waiting' => MeterPhoto::where('status', 'new')->count(),
            'photos' => MeterPhoto::with(['customer', 'reviewer'])->when($status !== 'all', fn ($q) => $q->where('status', $status))->latest()->paginate(10)->withQueryString()]);
    }

    public function photo(MeterPhoto $photo): View
    {
        $reads = MeterRead::where('customer_id', $photo->customer_id)->whereBetween('read_on', [$photo->taken_on->copy()->subDays(10), $photo->taken_on->copy()->addDays(3)])->orderBy('read_on')->get();
        $bill = $photo->customer->bills()->where('period_start', '<=', $photo->taken_on)->where('period_end', '>=', $photo->taken_on)->first() ?? $photo->customer->bills()->latest('billed_on')->first();

        return view('backend.corral.meter-photo', ['p' => $photo->load(['customer', 'file', 'reviewer']), 'reads' => $reads, 'bill' => $bill]);
    }

    public function image(MeterPhoto $photo): StreamedResponse
    {
        abort_unless($photo->file?->path && Storage::disk('local')->exists($photo->file->path), 404);

        return Storage::disk('local')->response($photo->file->path);
    }

    public function review(Request $request, MeterPhoto $photo): RedirectResponse
    {
        $in = $request->validate(['status' => ['required', 'in:'.implode(',', array_keys(MeterPhoto::OUTCOMES))], 'review_note' => ['nullable', 'string', 'max:500']]);
        DB::transaction(function () use ($photo, $in, $request) {
            $photo->update($in + ['reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
            WorkItem::where('queue', 'meter-photos')->where('customer_id', $photo->customer_id)->whereNull('resolved_at')->update(['resolved_at' => now(), 'resolved_by' => $request->user()->id]);
            $photo->customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Inquiry', 'priority' => 'Normal',
                'body' => 'Meter photo #'.$photo->id.' ('.number_format($photo->reading).' kWh on '.$photo->taken_on->format('n/j/Y').'): '.MeterPhoto::OUTCOMES[$in['status']].'.'.(! empty($in['review_note']) ? ' '.$in['review_note'] : '')]);
        });

        return redirect()->route('corral.meter-photos.show', $photo)->with('status', 'Saved: '.MeterPhoto::OUTCOMES[$in['status']].'.');
    }
}
