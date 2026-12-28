<?php

namespace App\Http\Controllers\Backend\Lando;

use App\Http\Controllers\Controller;
use App\Support\DeliveryChargeNotices;
use App\Support\RateChangeNotices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Astro → Rate Change Notices: upcoming month-to-month rate changes and the notices sent for them. */
class RateNoticeController extends Controller
{
    public function index(Request $request): View
    {
        $upcoming = RateChangeNotices::upcoming();

        return view('backend.lando.rate-notices', ['upcoming' => $upcoming, 'delivery' => DeliveryChargeNotices::upcoming(),
            'deliverySent' => DB::table('delivery_charge_notices as n')->join('customers as c', 'c.id', '=', 'n.customer_id')->join('tdsp_fees as f', 'f.id', '=', 'n.tdsp_fee_id')
                ->join('markets as m', 'm.id', '=', 'f.market_id')->select('n.*', 'c.account', 'c.name', 'm.short as area')->orderByDesc('n.id')->paginate(10, ['*'], 'dpage')->withQueryString(),
            'sent' => DB::table('rate_change_notices as n')->join('customers as c', 'c.id', '=', 'n.customer_id')->join('rates as r', 'r.id', '=', 'n.rate_id')->join('plans as p', 'p.id', '=', 'r.plan_id')
                ->select('n.*', 'c.account', 'c.name', 'p.name as plan')->orderByDesc('n.id')->paginate(10)->withQueryString()]);
    }

    /** Send the delivery charge notices now (the daily job does the same) */
    public function sendDelivery(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('configure'), 403);
        $n = DeliveryChargeNotices::send();

        return back()->with('status', $n ? $n.' delivery charge '.str('notice')->plural($n).' sent.' : 'No new delivery charge notices to send.');
    }
}
