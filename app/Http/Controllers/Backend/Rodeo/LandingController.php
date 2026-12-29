<?php

namespace App\Http\Controllers\Backend\Rodeo;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignLanding;
use App\Rules\ImagesDescribed;
use App\Support\SignupSteps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Rodeo → Landing Pages: a simple website page per campaign at /go/{slug}; its button starts sign-up with the
 * campaign's MSID and promo code, so sign-ups count toward the campaign.
 * Rodeo → Sign-up Drop-off: how many website visitors reach each sign-up step, week by week.
 */
class LandingController extends Controller
{
    public function index(Request $request): View
    {
        $edit = $request->filled('edit') ? CampaignLanding::find($request->integer('edit')) : null;

        return view('backend.rodeo.landings', ['rows' => CampaignLanding::with(['campaign', 'creator'])->latest('id')->paginate(10)->withQueryString(), 'edit' => $edit,
            'campaigns' => Campaign::orderByDesc('id')->limit(100)->get(['id', 'name', 'msid', 'promo_code'])]);
    }

    private function rules(?CampaignLanding $l): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('campaign_landings', 'slug')->ignore($l)],
            'campaign_id' => ['nullable', 'exists:campaigns,id'],
            'headline' => ['required', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:3000', new ImagesDescribed],
            'button_text' => ['required', 'string', 'max:40'],
            'msid' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'promo_code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'active' => ['boolean'],
        ];
    }

    private function fill(array $d): array
    {
        // A page tied to a campaign takes the campaign's MSID and promo code unless others were typed
        if (! empty($d['campaign_id']) && $c = Campaign::find($d['campaign_id'])) {
            $d['msid'] = ($d['msid'] ?? null) ?: (preg_replace('/\D.*$/', '', (string) $c->msid) ?: null);
            $d['promo_code'] = ($d['promo_code'] ?? null) ?: $c->promo_code;
        }

        return $d;
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->fill($request->validate($this->rules(null), ['slug.regex' => 'Use lowercase letters, numbers and dashes, like fall-savings.', 'msid.regex' => 'An MSID is digits only.']));
        $l = CampaignLanding::create($d + ['active' => $request->boolean('active', true), 'created_by' => $request->user()->id]);

        return redirect()->route('rodeo.landings')->with('status', 'Landing page made: '.$l->url());
    }

    public function update(Request $request, CampaignLanding $landing): RedirectResponse
    {
        $d = $this->fill($request->validate($this->rules($landing), ['slug.regex' => 'Use lowercase letters, numbers and dashes, like fall-savings.', 'msid.regex' => 'An MSID is digits only.']));
        $landing->update($d + ['active' => $request->boolean('active')]);

        return redirect()->route('rodeo.landings')->with('status', 'Landing page saved.');
    }

    public function dropoff(Request $request): View
    {
        $f = $request->validate(['weeks' => ['nullable', 'in:4,8,12'], 'msid' => ['nullable', 'string', 'max:20']]);
        $weeks = SignupSteps::weeks((int) ($f['weeks'] ?? 8), $f['msid'] ?? null);
        $total = collect(SignupSteps::STEPS)->map(fn ($l, $k) => $weeks->sum(fn ($w) => $w['counts'][$k]))->all();
        $msids = DB::table('signup_steps')->whereNotNull('msid')->distinct()->orderBy('msid')->pluck('msid');

        return view('backend.rodeo.dropoff', ['weeks' => $weeks, 'total' => $total, 'f' => $f, 'msids' => $msids]);
    }
}
