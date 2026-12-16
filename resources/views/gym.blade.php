@php
$nav=['dashboard'=>['Overview','M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z'],'members'=>['Members','M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M16 7a4 4 0 0 1 0 8m6 6v-2a4 4 0 0 0-3-4 M13 8a4 4 0 1 0-8 0 4 4 0 0 0 8 0'],'plans'=>['Membership Plans','m12 3 9 5-9 5-9-5 9-5z M3 12l9 5 9-5 M3 16l9 5 9-5'],'payments'=>['Payments','M3 5h18v14H3z M3 10h18 M7 15h4'],'renewals'=>['Renewals','M20 7v5h-5 M4 17v-5h5m10-3a8 8 0 0 0-13-3m-1 9a8 8 0 0 0 13 3'],'reminders'=>['Reminders','M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0'],'reports'=>['Reports','M3 4v16h18 M8 16v-4m5 4V8m5 8V5'],'settings'=>['Settings','M12 3l9 5v8l-9 5-9-5V8z M15 12a3 3 0 1 0-6 0 3 3 0 0 0 6 0']];
$section=explode('.',request()->route()->getName())[0];
$title=match($page){'dashboard'=>'Dashboard','member-form'=>isset($member)?'Edit Member':'Add Member','member'=>$member->full_name,'renew-form'=>'Renew Membership','plan-form'=>$plan?'Edit Plan':'Add Plan','payment-form'=>'Record Payment','reminder'=>'Reminder Details',default=>$nav[$section][0]};
$currency=['INR'=>'₹','USD'=>'$','EUR'=>'€','GBP'=>'£'][$settings['currency']]??'';
$money=fn ($cents)=>$currency.number_format($cents/100,$cents%100?2:0);
$minor=fn ($value)=>\App\Services\MembershipService::minor($value);
@endphp
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $title }} · {{ $settings['gym_name'] }}</title><link rel="stylesheet" href="{{ asset('vendor/select2/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('gym.css') }}?v={{ filemtime(public_path('gym.css')) }}">
    <script defer src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
    <script defer src="{{ asset('vendor/select2/select2.min.js') }}"></script><script defer src="{{ asset('gym.js') }}?v={{ filemtime(public_path('gym.js')) }}"></script></head>
<body><div class="shell">
<aside class="sidebar" id="navigation"><a class="brand" href="{{ route('dashboard') }}"><span class="brand-mark">@if($settings['logo'])<img src="{{ asset('storage/'.$settings['logo']) }}" alt="">@else<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10v4m3-7v10m12-10v10m3-7v4M6 12h12"/></svg>@endif</span><span>{{ $settings['gym_name'] }}<small>Gym management</small></span></a>
<nav aria-label="Main navigation">@foreach($nav as $name=>[$label,$path])<a class="{{ $name===$section?'selected':'' }}" href="{{ route($name==='dashboard'?$name:$name.'.index') }}" title="{{ $label }}" @if($name===$section) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg><span>{{ $label }}</span></a>@endforeach</nav>
<a class="sidebar-profile" href="{{ route('settings.index') }}#account"><span class="avatar">{{ mb_substr(auth()->user()->name,0,1) }}</span><span>{{ auth()->user()->name }}<small>Administrator</small></span></a></aside>
<div class="workspace"><header class="topbar"><div class="actions"><button class="button icon" type="button" data-nav aria-label="Toggle navigation" aria-controls="navigation">☰</button><strong class="top-label">{{ $nav[$section][0] }}</strong></div>
<div class="actions"><form class="global-search" action="{{ route('members.index') }}" role="search"><input type="search" name="q" placeholder="Search members" aria-label="Search members" maxlength="120"></form>
<a class="button icon" href="{{ route('renewals.index') }}" aria-label="Upcoming renewals"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $nav['reminders'][1] }}"/></svg></a>
<details class="account-menu"><summary aria-label="Account menu" class="avatar">{{ mb_substr(auth()->user()->name,0,1) }}</summary><div class="card panel stack"><a href="{{ route('settings.index') }}#account">Account settings</a><form method="post" action="{{ route('logout') }}">@csrf<button class="button">Sign out</button></form></div></details></div></header>
<main class="content">@if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="heading"><div>@if($page==='dashboard')<p class="muted date">{{ today()->format('l, j F Y') }}</p>@endif<h1>{{ $title }}</h1>@if($page==='dashboard')<p class="muted">Welcome back, {{ str(auth()->user()->name)->before(' ') }}. Here’s what’s happening at your gym.</p>@endif</div>
@if(in_array($page,['dashboard','members','plans','payments']))<a class="button primary" href="{{ route(match($page){'plans'=>'plans.create','payments'=>'payments.create',default=>'members.create'}) }}">＋ {{ match($page){'plans'=>'Add plan','payments'=>'Record payment',default=>'Add member'} }}</a>@endif</div>
@include('gym.'.$page)
</main></div></div></body></html>
