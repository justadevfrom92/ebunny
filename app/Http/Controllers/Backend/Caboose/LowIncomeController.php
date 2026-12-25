<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\LowIncome;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Caboose → Low-Income Program: who's on the discount, who's due to re-certify, who just dropped off. */
class LowIncomeController extends Controller
{
    public function index(Request $request): View
    {
        $show = in_array($request->query('show'), ['on', 'ending', 'ended'], true) ? $request->query('show') : 'on';
        $days = config('billing.low_income.remind_days');
        $q = match ($show) {
            'on' => LowIncome::enrolled()->orderBy('low_income_expires_on'),
            'ending' => LowIncome::enrolled()->where('low_income_expires_on', '<=', today()->addDays($days))->orderBy('low_income_expires_on'),
            'ended' => Customer::whereNotNull('low_income_certified_on')->where('low_income_expires_on', '<', today())->where('low_income_expires_on', '>=', today()->subDays(90))->orderByDesc('low_income_expires_on'),
        };

        return view('backend.caboose.low-income', ['rows' => $q->paginate(10)->withQueryString(), 'show' => $show, 'counts' => [
            'on' => LowIncome::enrolled()->count(), 'ending' => LowIncome::enrolled()->where('low_income_expires_on', '<=', today()->addDays($days))->count(),
            'ended' => Customer::whereNotNull('low_income_certified_on')->where('low_income_expires_on', '<', today())->where('low_income_expires_on', '>=', today()->subDays(90))->count()]]);
    }
}
