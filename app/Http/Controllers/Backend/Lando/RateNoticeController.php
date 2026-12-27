<?php

namespace App\Http\Controllers\Backend\Lando;

use App\Http\Controllers\Controller;
use App\Support\RateChangeNotices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Astro → Rate Change Notices: upcoming month-to-month rate changes and the notices sent for them. */
class RateNoticeController extends Controller
{
    public function index(Request $request): View
    {
        $upcoming = RateChangeNotices::upcoming();

        return view('backend.lando.rate-notices', ['upcoming' => $upcoming,
            'sent' => DB::table('rate_change_notices as n')->join('customers as c', 'c.id', '=', 'n.customer_id')->join('rates as r', 'r.id', '=', 'n.rate_id')->join('plans as p', 'p.id', '=', 'r.plan_id')
                ->select('n.*', 'c.account', 'c.name', 'p.name as plan')->orderByDesc('n.id')->paginate(10)->withQueryString()]);
    }
}
