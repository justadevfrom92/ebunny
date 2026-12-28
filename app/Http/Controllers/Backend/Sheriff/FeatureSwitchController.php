<?php

namespace App\Http\Controllers\Backend\Sheriff;

use App\Http\Controllers\Controller;
use App\Models\FeatureSwitch;
use App\Models\HistoryItem;
use App\Models\User;
use App\Support\Feature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Sheriff → Feature Switches: turn features on or off without a code change (config admin.feature_switches).
 * Sheriff → Settings History: every change to settings (plans, rates, fees, roles, sites, switches, IPs, banners …), who and what.
 */
class FeatureSwitchController extends Controller
{
    public function index(): View
    {
        $rows = FeatureSwitch::with('changer')->get()->keyBy('key');

        return view('backend.sheriff.features', ['features' => collect(config('admin.feature_switches'))->map(fn ($f, $k) => ['app' => $f[0], 'name' => $f[1], 'off' => $f[2], 'row' => $rows[$k] ?? null])
            ->sortBy(fn ($f) => $f['app'].$f['name'])]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        abort_unless($request->user()->can('configure'), 403);
        abort_unless(config('admin.feature_switches.'.$key), 404);
        $d = $request->validate(['on' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:200', Rule::requiredIf(! $request->boolean('on'))]],
            ['note.required' => 'Say why it\'s being turned off.']);
        $row = FeatureSwitch::firstOrNew(['key' => $key]);
        $row->fill(['on' => (bool) $d['on'], 'note' => $d['note'] ?? null, 'changed_by' => $request->user()->id])->save();
        Feature::flush();

        return back()->with('status', config('admin.feature_switches.'.$key)[1].' turned '.($row->on ? 'on' : 'off').'.');
    }

    /** Groups of history items that are settings, not customer accounts */
    public function history(Request $request): View
    {
        $f = $request->validate(['what' => ['nullable', 'string', 'max:60'], 'staff' => ['nullable', 'integer'], 'days' => ['nullable', 'in:7,30,90,365']]);
        $base = HistoryItem::where('group', 'Admin Changes')->whereNotIn('model', ['User_model', 'ItemLead_model', 'ItemPartner_model'])->where('created_at', '>=', now()->subDays((int) ($f['days'] ?? 30)));
        $models = (clone $base)->distinct()->orderBy('model')->pluck('model');
        $q = (clone $base)->with('user')->when($f['what'] ?? null, fn ($q, $m) => $q->where('model', $m))->when($f['staff'] ?? null, fn ($q, $s) => $q->where('user_id', $s));

        return view('backend.sheriff.settings-history', ['rows' => $q->latest('id')->paginate(10)->withQueryString(), 'models' => $models, 'f' => $f,
            'staff' => User::whereIn('id', (clone $base)->select('user_id'))->orderBy('name')->get(['id', 'name'])]);
    }

    /** "Plan_model" → "Plan" */
    public static function modelName(string $model): string
    {
        return trim(preg_replace('/(?<!^)([A-Z])/', ' $1', str_replace(['_model', 'Item'], '', $model)));
    }
}
