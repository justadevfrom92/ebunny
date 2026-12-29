@extends('frontend.layouts.main')
@section('title', 'Profile & Preferences')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Profile & Preferences">
  <form method="post" action="{{ route('myaccount.profile.update') }}" class="co-card">@csrf @method('put')
    <h3>Contact</h3>
    <div class="form-2">
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" required value="{{ old('email', $c->email) }}"></div>
      <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" required value="{{ old('phone', $c->phone) }}"></div>
    </div>
    <div class="form-2" style="margin-top:16px">
      <div class="field"><label for="preferred_name">Preferred Name (optional)</label><input id="preferred_name" name="preferred_name" maxlength="60" value="{{ old('preferred_name', $c->preferred_name) }}" placeholder="What you like to be called"></div>
    </div>
    <div class="form-2" style="margin-top:16px">
      <div class="field"><label for="phone_type">Phone Type</label><select id="phone_type" name="phone_type">@foreach (['mobile' => 'Mobile', 'landline' => 'Landline', 'voip' => 'Internet / VoIP'] as $v => $l)<option value="{{ $v }}" @selected(old('phone_type', $c->phone_type) === $v)>{{ $l }}</option>@endforeach</select></div>
      <div class="field"><label for="language">Language</label><select id="language" name="language">@foreach (['English', 'Spanish'] as $l)<option @selected(old('language', $c->language) === $l)>{{ $l }}</option>@endforeach</select></div>
    </div>
    @if (\App\Models\RewardRule::stars('birthday'))
    <div class="form-2" style="margin-top:16px">
      <div class="field"><label for="birth_month">Birthday Month (optional)</label><select id="birth_month" name="birth_month"><option value="">—</option>@foreach (range(1, 12) as $m)<option value="{{ $m }}" @selected((int) old('birth_month', $c->birth_month) === $m)>{{ \Illuminate\Support\Carbon::create(2024, $m, 1)->locale(app()->getLocale())->translatedFormat('F') }}</option>@endforeach</select></div>
      <div class="field"><label for="birth_day">Day</label><select id="birth_day" name="birth_day"><option value="">—</option>@foreach (range(1, 31) as $d)<option value="{{ $d }}" @selected((int) old('birth_day', $c->birth_day) === $d)>{{ $d }}</option>@endforeach</select></div>
    </div>
    <p class="muted-text" style="margin:6px 0 0">Get {{ (int) \App\Models\RewardRule::stars('birthday')->stars }} {{ config('brand.rewards') }} stars on your birthday. We only keep the month and day.</p>
    @foreach (['birth_month', 'birth_day'] as $f)@error($f)<p class="err">{{ $message }}</p>@enderror @endforeach
    @endif
    <h3 style="margin-top:20px">Billing Address</h3>
    <div class="field"><label for="billing_street">Street</label><input id="billing_street" name="billing_street" required value="{{ old('billing_street', $c->billing_street ?? $c->address) }}"></div>
    <div class="form-3" style="margin-top:16px">
      <div class="field"><label for="billing_city">City</label><input id="billing_city" name="billing_city" required value="{{ old('billing_city', $c->billing_city ?? $c->city) }}"></div>
      <div class="field"><label for="billing_state">State</label><input id="billing_state" name="billing_state" required maxlength="2" value="{{ old('billing_state', $c->billing_state ?? 'TX') }}"></div>
      <div class="field"><label for="billing_zip">Zip</label><input id="billing_zip" name="billing_zip" required maxlength="5" value="{{ old('billing_zip', $c->billing_zip ?? $c->zip) }}"></div>
    </div>
    <label class="check" style="margin-top:16px"><input type="checkbox" name="marketing_opt_in" value="1" @checked($c->marketing_opt_in) data-optin> Email me offers and energy-saving tips</label>
    @if ($c->marketing_opt_in)
      {{-- Shown when they uncheck it: why (optional) --}}
      <div class="opt-out-why" data-optout hidden>
        <div class="field" style="margin-top:12px"><label for="opt_out_reason">Mind telling us why? (optional)</label><select id="opt_out_reason" name="opt_out_reason"><option value="">Choose a reason…</option>
          @foreach (collect(config('corral.opt_out_reasons'))->except('none') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="field" style="margin-top:12px"><label for="opt_out_comment">Anything else? (optional)</label><input id="opt_out_comment" name="opt_out_comment" maxlength="500"></div>
      </div>
      <script>(function () { var c = document.querySelector('[data-optin]'), w = document.querySelector('[data-optout]'); if (c && w) c.addEventListener('change', function () { w.hidden = c.checked; }); })();</script>
    @endif
    <button class="btn" style="margin-top:16px">Save Profile</button>
  </form>

  {{-- Text Messages: the window routine texts may come in (urgent ones, like outages, can come any time) --}}
  @php [$tS, $tE] = \App\Support\TextHours::window($c); @endphp
  <form method="post" action="{{ route('myaccount.text-hours') }}" class="co-card" style="margin-top:20px" id="text-hours">@csrf @method('put')
    <h3>Text Messages</h3>
    <p class="muted" style="margin:0 0 12px">When we can text you about your account. Pick a window of at least {{ config('corral.text_hours.min_hours') }} hours.</p>
    <div class="form-3">
      <div class="field"><label for="text_start_hour">From</label><select id="text_start_hour" name="start">
        @foreach (\App\Support\TextHours::startHours() as $h)<option value="{{ $h }}" @selected((int) old('start', $tS) === $h)>{{ \App\Support\TextHours::hourLabel($h) }}</option>@endforeach
      </select></div>
      <div class="field"><label for="text_end_hour">Until</label><select id="text_end_hour" name="end">
        @foreach (\App\Support\TextHours::endHours() as $h)<option value="{{ $h }}" @selected((int) old('end', $tE) === $h)>{{ \App\Support\TextHours::hourLabel($h) }}</option>@endforeach
      </select></div>
    </div>
    @error('end')<p class="err">{{ $message }}</p>@enderror
    <button class="btn" style="margin-top:16px">Save Text Times</button>
    <p class="muted" style="margin:12px 0 0">Urgent texts, like outages, service emergencies, disconnect or reconnect notices and account security alerts, can still come any time.</p>
  </form>

  {{-- Usage alerts: a text or email when this month is on pace to pass the limit they set --}}
  @php $m = \App\Support\UsageAlerts::month($c); @endphp
  <form method="post" action="{{ route('myaccount.usage-alerts') }}" class="co-card" style="margin-top:20px" id="usage-alerts">@csrf @method('put')
    <h3>Usage Alerts</h3>
    <p class="muted" style="margin:0 0 12px">We'll let you know once a month if you're on pace to use more than your limit.@if ($m['days']) So far this month: <b>{{ number_format($m['used']) }} kWh</b>, on pace for about <b>{{ number_format($m['projected']) }} kWh</b>.@endif</p>
    <label class="check"><input type="checkbox" name="usage_alert" value="1" @checked(old('usage_alert', $c->usage_alert))> Send me usage alerts</label>
    <div class="form-3" style="margin-top:12px">
      <div class="field"><label for="usage_alert_kwh">Alert me over (kWh a month)</label><input id="usage_alert_kwh" name="usage_alert_kwh" type="number" min="100" max="20000" step="50" value="{{ old('usage_alert_kwh', $c->usage_alert_kwh ?? \App\Support\UsageAlerts::suggestedLimit($c)) }}"></div>
      <div class="field"><label for="usage_alert_channel">By</label><select id="usage_alert_channel" name="usage_alert_channel">
        <option value="sms" @selected(old('usage_alert_channel', $c->usage_alert_channel) === 'sms')>Text to {{ $c->phone }}</option>
        <option value="email" @selected(old('usage_alert_channel', $c->usage_alert_channel) === 'email')>Email to {{ $c->email }}</option>
      </select></div>
    </div>
    <label class="check" style="margin-top:12px"><input type="checkbox" name="spike_alert" value="1" @checked(old('spike_alert', $c->spike_alert))> Also tell me when one day's use is much higher than usual (at most once a week)</label>
    <label class="check" style="margin-top:12px"><input type="checkbox" name="weekly_usage_email" value="1" @checked(old('weekly_usage_email', $c->weekly_usage_email))> Email me a weekly usage summary every Monday</label>
    @error('usage_alert_kwh')<p class="err">{{ $message }}</p>@enderror
    <button class="btn" style="margin-top:16px">Save Usage Alerts</button>
  </form>

  {{-- Monthly budget: one heads-up a billing cycle when the next bill is on pace to go over it --}}
  @php $bud = \App\Support\Budget::status($c); @endphp
  <form method="post" action="{{ route('myaccount.budget') }}" class="co-card" style="margin-top:20px" id="budget">@csrf @method('put')
    <h3>Monthly Budget</h3>
    <p class="muted" style="margin:0 0 12px">Set the most you'd like a bill to be. We'll let you know once a billing cycle if your next bill is on pace to go over it.@if ($bud) Right now your next bill is on pace for about <b>${{ number_format($bud['projected'], 2) }}</b>.@endif</p>
    <div class="form-3">
      <div class="field"><label for="budget_amount">Budget ($ a month)</label><input id="budget_amount" name="budget_amount" type="number" inputmode="numeric" min="{{ config('billing.budget.min') }}" max="{{ config('billing.budget.max') }}" step="1" value="{{ old('budget_amount', $c->budget_amount ? (int) $c->budget_amount : '') }}" placeholder="No budget"></div>
    </div>
    @error('budget_amount')<p class="err">{{ $message }}</p>@enderror
    <button class="btn" style="margin-top:16px">Save Budget</button>
    <p class="muted" style="margin:12px 0 0">Leave it blank and save to turn budget alerts off.</p>
  </form>

  {{-- How We Contact You: text, email or both for each kind of message --}}
  <form method="post" action="{{ route('myaccount.contact-prefs') }}" class="co-card" style="margin-top:20px" id="contact-prefs">@csrf @method('put')
    <h3>How We Contact You</h3>
    <p class="muted" style="margin:0 0 12px">Pick how you'd like to hear from us about each of these. Texts go to {{ $c->phone ?: 'your phone' }} and emails to {{ $c->email ?: 'your email' }}.</p>
    <div class="form-2">
      @foreach (config('myaccount.contact_topics') as $k => [$tLabel])
        <div class="field"><label for="cp-{{ $k }}">{{ $tLabel }}</label><select id="cp-{{ $k }}" name="prefs[{{ $k }}]">
          @foreach (\App\Support\ContactPrefs::CHOICES as $v => $vl)<option value="{{ $v }}" @selected(old('prefs.'.$k, ($c->contact_prefs ?? [])[$k] ?? '') === $v)>{{ $vl }}</option>@endforeach
        </select></div>
      @endforeach
    </div>
    <label class="check" style="margin-top:16px"><input type="checkbox" name="peak_alerts" value="1" @checked(old('peak_alerts', $c->peak_alerts) || $c->hasProduct('Peak Perks') || $c->hasProduct('Peak Perks+')) @disabled($c->hasProduct('Peak Perks') || $c->hasProduct('Peak Perks+'))> Text me the day before a peak day, when using less helps keep prices down</label>
    @if ($c->hasProduct('Peak Perks') || $c->hasProduct('Peak Perks+'))<p class="muted" style="margin:6px 0 0">You get these with Peak Perks.</p>@endif
    @error('prefs')<p class="err">{{ $message }}</p>@enderror
    <button class="btn" style="margin-top:16px">Save Contact Choices</button>
    <p class="muted" style="margin:12px 0 0">Usage alerts follow the choice on the Usage Alerts card. Urgent messages, like outages, disconnect notices and security alerts, still come the fastest way.</p>
  </form>

  <form method="post" action="{{ route('myaccount.password') }}" class="co-card" style="margin-top:20px">@csrf @method('put')
    <h3>Change Password</h3>
    <div class="form-3">
      <div class="field"><label for="current_password">Current</label><input id="current_password" name="current_password" type="password" required autocomplete="current-password"></div>
      <div class="field"><label for="new_password">New</label><input id="new_password" name="password" type="password" required minlength="8" autocomplete="new-password"></div>
      <div class="field"><label for="password_confirmation">Confirm</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></div>
    </div>
    <button class="btn" style="margin-top:16px">Change Password</button>
  </form>

  <div class="co-card" style="margin-top:20px"><h3>Authorized Users</h3>
    <p class="muted-text">People who may call about this account.</p>
    @forelse ($c->authorized_users ?? [] as $i => $u)
      <div class="ma-line"><span>{{ $u['name'] }}@if (! empty($u['relationship'])) <small>({{ $u['relationship'] }})</small>@endif · {{ $u['phone'] }}</span><form method="post" action="{{ route('myaccount.authorized.remove', $i) }}">@csrf @method('delete')<button class="link">Remove</button></form></div>
    @empty <p>None.</p> @endforelse
    <form method="post" action="{{ route('myaccount.authorized.store') }}" class="form-3" style="margin-top:12px">@csrf
      <div class="field"><label for="au-name">Name</label><input id="au-name" name="name" required></div>
      <div class="field"><label for="au-phone">Phone</label><input id="au-phone" name="phone" type="tel" required></div>
      <div class="field"><label for="au-rel">Relationship (optional)</label><select id="au-rel" name="relationship"><option value="">—</option>@foreach (config('corral.authorized_relationships') as $r)<option>{{ $r }}</option>@endforeach</select></div>
      <div class="field" style="align-self:end"><button class="btn btn-outline btn-block">Add</button></div>
      @if ($errors->hasAny(['name', 'phone', 'relationship']))<p class="site-alert" role="alert" style="grid-column:1/-1">{{ $errors->first('name') ?: ($errors->first('phone') ?: $errors->first('relationship')) }}</p>@endif
    </form>
  </div>

  {{-- Sign-in history: this login's recent sign-ins; sign out every other device --}}
  @php $signIns = \App\Models\CustomerSignIn::where('customer_id', auth('customer')->id())->latest('created_at')->limit(10)->get(); $here = session()->getId(); @endphp
  <div class="co-card" style="margin-top:20px" id="sign-ins"><h3>Sign-In History</h3>
    <p class="muted-text">Where your login was used recently. Don't recognize one? Change your password, then sign out other devices.</p>
    <table class="price-table signin-table"><thead><tr><th>Signed in</th><th>Device</th><th>Last used</th></tr></thead><tbody>
    @forelse ($signIns as $s)
      <tr><td>{{ $s->created_at->setTimezone('America/Chicago')->format('M j, Y g:i A') }}</td>
        <td>{{ $s->device() }}<br><small class="muted-text">{{ $s->ip }}</small></td>
        <td>@if ($s->session_id === $here)<b>This device</b>@elseif ($s->signed_out_at)Signed out {{ $s->signed_out_at->setTimezone('America/Chicago')->format('M j') }}@else{{ $s->last_seen_at?->diffForHumans() ?? '—' }}@endif</td></tr>
    @empty <tr><td colspan="3">No sign-ins yet.</td></tr> @endforelse
    </tbody></table>
    <form method="post" action="{{ route('myaccount.sign-out-others') }}" style="margin-top:12px">@csrf<button class="btn btn-outline">Sign Out Other Devices</button></form>
  </div>

  <div class="co-card" style="margin-top:20px"><h3>Download My Data</h3>
    <p class="muted-text">A .zip file with your account details, bills, payments, daily usage, plans, messages we sent you and your sign-ins, as spreadsheets.</p>
    <a class="btn btn-outline" href="{{ route('myaccount.data-download') }}">Download My Data</a>
  </div>

  <div class="co-card" style="margin-top:20px"><h3>Linked Accounts</h3>
    <p>@forelse ($c->linked_accounts ?? [] as $a){{ $a }}@if (! $loop->last), @endif @empty None. @endforelse</p>
    <form method="post" action="{{ route('myaccount.link') }}" class="form-3">@csrf
      <div class="field"><label for="la-account">Account #</label><input id="la-account" name="account" required></div>
      <div class="field"><label for="la-zip">Service Zip</label><input id="la-zip" name="zip" required maxlength="5"></div>
      <div class="field" style="align-self:end"><button class="btn btn-outline btn-block">Link Account</button></div>
    </form>
  </div>
</x-frontend.myaccount>
@endsection
