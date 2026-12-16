<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Gym management</title><link rel="stylesheet" href="{{ asset('gym.css') }}"></head>
<body class="auth"><main class="card panel stack auth-card">
<div class="brand"><span class="brand-mark">▥</span> Gym management</div>
<h1>{{ ['login'=>'Welcome back','forgot'=>'Reset your password','reset'=>'Choose a new password'][$mode] }}</h1>
@if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
<form class="stack" method="post" action="{{ match($mode){'forgot'=>route('password.email'),'reset'=>route('password.update'),default=>route('login')} }}">@csrf
@if($mode==='reset')<input type="hidden" name="token" value="{{ $token }}">@endif
<x-gym-field name="email" label="Email address" type="email" :value="request('email')" autocomplete="username" required/>
@if($mode!=='forgot')<x-gym-field name="password" label="Password" type="password" :autocomplete="$mode==='login'?'current-password':'new-password'" required/>@endif
@if($mode==='reset')<x-gym-field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required/>@endif
@if($mode==='login')<label><input type="checkbox" name="remember" value="1"> Remember me</label>@endif
<button class="button primary">{{ ['login'=>'Sign in','forgot'=>'Send reset link','reset'=>'Update password'][$mode] }}</button></form>
<a class="text-link" href="{{ $mode==='login'?route('password.request'):route('login') }}">{{ $mode==='login'?'Forgot your password?':'Back to sign in' }}</a>
</main></body></html>
