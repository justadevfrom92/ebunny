<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Customer;
use App\Support\AreaCheck;
use App\Support\BillDelivery;
use App\Support\CombinedStatementPdf;
use App\Support\ServiceOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Corral: bounced bill emails, service orders in progress, and customers whose bills keep growing. */
class OpsToolsController extends Controller
{
    private function page(Request $request, Collection $items): LengthAwarePaginator
    {
        $page = max(1, $request->integer('page', 1));

        return new LengthAwarePaginator($items->forPage($page, 10)->values(), $items->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()]);
    }

    // ---------- Utility area check ----------

    /** Open accounts whose ZIP is in a different utility area than the account's (App\Support\AreaCheck) */
    public function areaMismatches(Request $request): View
    {
        $all = AreaCheck::all();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator($all->forPage($page, 10)->values(), $all->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('backend.corral.area-mismatches', ['rows' => $rows]);
    }

    // ---------- Bill delivery ----------

    public function bouncedBills(Request $request): View
    {
        $days = in_array($request->integer('days'), [30, 60, 90], true) ? $request->integer('days') : 60;

        return view('backend.corral.bounced-bills', ['days' => $days,
            'emails' => BillDelivery::bounced($days)->with(['customer', 'bill'])->latest('cl.id')->paginate(10)->withQueryString()]);
    }

    public function resendBill(Request $request, Customer $customer, Bill $bill): RedirectResponse
    {
        abort_unless($bill->customer_id === $customer->id, 404);

        return back()->with('status', BillDelivery::resend($bill, $request->user()));
    }

    /** The combined statement for a customer with linked properties (the same PDF they get in My Account) */
    public function statement(Customer $customer): Response
    {
        abort_unless($customer->properties()->count() > 1, 404);

        return response(CombinedStatementPdf::make($customer), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="combined-statement-'.$customer->account.'.pdf"']);
    }

    // ---------- Service orders ----------

    public const SHOW = ['progress' => 'In progress', 'stuck' => 'Stuck', 'rejected' => 'Rejected by the utility'];

    public function serviceOrders(Request $request): View
    {
        $show = array_key_exists((string) $request->query('show'), self::SHOW) ? $request->query('show') : 'progress';
        $all = ServiceOrder::open();
        $counts = ['progress' => $all->where('o.rejected', false)->count(), 'stuck' => $all->filter(fn ($r) => $r['o']['stuck'] && ! $r['o']['rejected'])->count(), 'rejected' => $all->where('o.rejected', true)->count()];
        $rows = match ($show) {
            'stuck' => $all->filter(fn ($r) => $r['o']['stuck'] && ! $r['o']['rejected']),
            'rejected' => $all->where('o.rejected', true),
            default => $all->where('o.rejected', false),
        };

        return view('backend.corral.service-orders', ['show' => $show, 'counts' => $counts,
            'orders' => $this->page($request, $rows->sortBy(fn ($r) => [$r['o']['stuck'] ? 0 : 1, $r['o']['sent_on']?->timestamp ?? $r['c']->created_at->timestamp])->values())]);
    }

    // ---------- Rising bills ----------

    public function risingBills(Request $request): View
    {
        $cfg = config('corral.rising_bills');
        $min = in_array($request->integer('min'), $cfg['choices'], true) ? $request->integer('min') : $cfg['min_growth'];
        $rows = Customer::with(['plan', 'bills' => fn ($q) => $q->orderByDesc('billed_on')])->whereIn('status', config('corral.weather_statuses'))->whereNull('merged_into_id')->get()
            ->map(function ($c) use ($min) {
                $last = $c->bills->take(3)->reverse()->values();
                if ($last->count() < 3 || (float) $last[0]->amount <= 0) {
                    return null;
                }
                [$a, $b, $z] = [(float) $last[0]->amount, (float) $last[1]->amount, (float) $last[2]->amount];
                $growth = ($z - $a) / $a * 100;
                if (! ($a < $b && $b < $z) || $growth < $min) {
                    return null;
                }
                $kwhA = max(1, (int) $last[0]->kwh);

                return ['c' => $c, 'bills' => $last, 'growth' => $growth, 'kwh_growth' => ((int) $last[2]->kwh - $kwhA) / $kwhA * 100, 'added' => $z - $a];
            })->filter()->sortByDesc('growth')->values();

        return view('backend.corral.rising-bills', ['min' => $min, 'choices' => $cfg['choices'], 'rows' => $this->page($request, $rows), 'total' => $rows->count()]);
    }
}
