<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\CampaignLanding;
use App\Support\Feature;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Campaign landing pages (Rodeo → Landing Pages): /go/{slug}. The button carries the campaign's MSID and promo code into sign-up. */
class LandingController extends Controller
{
    public function show(string $slug): View|RedirectResponse
    {
        $page = CampaignLanding::where('slug', $slug)->where('active', true)->first();
        if (! $page || ! Feature::on('campaign_landings')) {
            return redirect('/');
        }
        $page->increment('visits');

        return view('frontend.landing', ['page' => $page]);
    }
}
