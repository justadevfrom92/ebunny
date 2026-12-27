<?php

namespace App\Http\Controllers\Backend\Lando;

use App\Http\Controllers\Controller;
use App\Models\EflPrice;
use App\Models\Market;
use App\Models\Plan;
use App\Support\EflCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Astro → EFL Price Check: printed EFL prices against the live rates, and entering what an EFL says. */
class EflPriceController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['show' => ['nullable', Rule::in(['mismatch', 'missing', 'match'])]]);
        $rows = EflCheck::rows();
        $show = $request->filled('show') ? $rows->where('status', $request->query('show')) : $rows->sortBy(fn ($r) => ['mismatch' => 0, 'missing' => 1, 'match' => 2][$r['status']])->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('backend.lando.efl-check', ['p' => new LengthAwarePaginator($show->forPage($page, 10)->values(), $show->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'counts' => $rows->countBy('status')]);
    }

    public function edit(Plan $plan, Market $market): View
    {
        $live = EflCheck::live($plan, $market->id);
        abort_unless($live, 404);

        return view('backend.lando.efl-price', ['plan' => $plan, 'market' => $market, 'live' => $live, 'printed' => EflPrice::where('plan_id', $plan->id)->where('market_id', $market->id)->first()]);
    }

    public function update(Request $request, Plan $plan, Market $market): RedirectResponse
    {
        abort_unless(EflCheck::live($plan, $market->id), 404);
        $price = ['required', 'numeric', 'min:0.1', 'max:200'];
        $data = $request->validate(['kwh500' => $price, 'kwh1000' => $price, 'kwh2000' => $price, 'effective_on' => ['required', 'date']]);
        EflPrice::updateOrCreate(['plan_id' => $plan->id, 'market_id' => $market->id], $data + ['user_id' => $request->user()->id]);
        $r = EflCheck::rows()->first(fn ($r) => $r['plan']->is($plan) && $r['market']->is($market));

        return redirect()->route('astro.efl.index')->with('status', 'EFL prices saved for '.$plan->name.' ('.$market->short.'): '.($r && $r['status'] === 'match' ? 'they match the live rates.' : 'they do not match the live rates at '.collect($r['off'] ?? [])->map(fn ($k) => number_format($k).' kWh')->implode(', ').'.'));
    }
}
