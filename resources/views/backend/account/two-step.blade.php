@extends('backend.layouts.app')

@section('crumb', 'Two-Step Sign-in')

{{-- Two-step sign-in: after your password, a 6-digit code from an authenticator app on your phone --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Two-Step Sign-in', 'sub' => $u->hasTwoStep() ? 'On since '.$u->two_factor_confirmed_at->format('n/j/Y').' · '.$u->backupCodesLeft().' backup codes left' : 'Off'])

    @if ($u->role?->require_two_step && ! $u->hasTwoStep() && ! $loggedInAs)
        <div class="alert bad" role="alert">Your role ({{ $u->role->name }}) requires two-step sign-in. Set it up to keep using the admin.</div>
    @endif
    @if ($loggedInAs)
        <div class="banner-note">You're using Log in as, so you can't change this person's two-step sign-in.</div>
    @elseif ($codes)
        <div class="panel secure-panel"><div class="secure-head"><h2>Save Your Backup Codes</h2></div>
            <div class="panel-body form-stack">
                <p>Each code works once, if you don't have your phone. Print them or keep them somewhere safe. They won't be shown again.</p>
                <div class="backup-codes mono">@foreach ($codes as $c)<span>{{ $c }}</span>@endforeach</div>
                <button type="button" class="btn ghost" onclick="window.print()">Print</button>
            </div>
        </div>
    @endif

    @unless ($loggedInAs)
        @if ($u->hasTwoStep())
            <div class="grid-2">
                <form method="post" action="{{ route('admin.account.two-step.codes') }}" class="panel">@csrf
                    <div class="panel-head"><h2>Backup Codes</h2><span class="muted">{{ $u->backupCodesLeft() }} left</span></div>
                    <div class="panel-body form-stack">
                        <p class="help">Make new ones if you've used most of them or lost the list. The old ones stop working.</p>
                        <div class="field"><label for="pw1">Your Password</label><input id="pw1" name="password" type="password" autocomplete="current-password" required>
                            @error('password')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
                        <button class="btn">Make New Backup Codes</button>
                    </div>
                </form>
                @if ($u->role?->require_two_step)
                    <div class="panel"><div class="panel-head"><h2>Turn Off</h2></div><div class="panel-body"><p class="help">Your role ({{ $u->role->name }}) requires two-step sign-in, so it stays on. New phone? Make new backup codes, then an administrator can turn it off in Sheriff so you can set it up again.</p></div></div>
                @else
                <form method="post" action="{{ route('admin.account.two-step.off') }}" class="panel" data-confirm="Turn off two-step sign-in?|Your password alone will sign you in.|Turn Off">@csrf @method('delete')
                    <div class="panel-head"><h2>Turn Off</h2></div>
                    <div class="panel-body form-stack">
                        <p class="help">Your password alone will sign you in.</p>
                        <div class="field"><label for="pw2">Your Password</label><input id="pw2" name="password" type="password" autocomplete="current-password" required></div>
                        <button class="btn danger">Turn Off Two-Step Sign-in</button>
                    </div>
                </form>
                @endif
            </div>
        @elseif ($pending)
            <div class="panel"><div class="panel-head"><h2>Set Up Your App</h2></div>
                <div class="panel-body">
                    <form method="post" action="{{ route('admin.account.two-step.confirm') }}" class="form-stack">@csrf
                        <p><b>1.</b> Open an authenticator app on your phone (Google Authenticator, Microsoft Authenticator, 1Password…), choose to add an account by entering a key, and type this key (time-based, 6 digits):</p>
                        <div class="two-step-key mono">{{ $key }}</div>
                        <p class="help">On a phone, <a href="{{ $uri }}">tap here</a> to open your authenticator app with the key filled in.</p>
                        <p><b>2.</b> Type the 6-digit code the app shows.</p>
                        <div class="field"><label for="code">Code</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus>
                            @error('code')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
                        <button class="btn cyan">Turn On</button>
                    </form>
                </div>
            </div>
        @else
            <form method="post" action="{{ route('admin.account.two-step.start') }}" class="panel">@csrf
                <div class="panel-head"><h2>Turn On</h2></div>
                <div class="panel-body form-stack">
                    <p>After your password, you'll type a 6-digit code from an app on your phone. Someone who learns your password still can't sign in without your phone.</p>
                    <div class="field"><label for="pw">Your Password</label><input id="pw" name="password" type="password" autocomplete="current-password" required>
                        @error('password')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
                    <button class="btn cyan">Set Up Two-Step Sign-in</button>
                </div>
            </form>
        @endif
    @endunless
@endsection
