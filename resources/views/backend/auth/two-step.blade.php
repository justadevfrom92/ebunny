<!DOCTYPE html>
<html lang="en">
<head>
    @include('backend.partials.head')
    <title>Two-Step Sign-in · {{ config('brand.name') }}</title>
</head>
<body>
<div class="login-wrap">
    <form class="login" method="post" action="{{ route('admin.login.two-step.check') }}">
        @csrf
        <div class="brand">
            <img src="/shared/img/logo-mark-on-dark.svg" alt="{{ config('brand.name') }} logo" width="36" height="36">
            <div><strong>{{ config('brand.wordmark') }}</strong><span>Admin Tools</span></div>
        </div>
        <h2 style="margin:0">Two-Step Sign-in</h2>
        <p class="muted" style="margin:0">{{ $user?->name }}: enter the 6-digit code from your authenticator app.</p>
        <div class="field"><label for="code">Code</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required autofocus placeholder="123 456"></div>
        <div class="err" role="alert">{{ $errors->first() }}</div>
        <button class="btn cyan">Sign In</button>
        <p class="muted" style="margin:0;font-size:.85rem">No phone? Type one of your backup codes instead. Lost both? Ask an administrator to turn two-step sign-in off for you in Sheriff.</p>
        <a href="{{ route('admin.login') }}" class="muted" style="text-align:center;font-size:.85rem">← Use a different account</a>
    </form>
</div>
</body>
</html>
