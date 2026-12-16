@props(['label','value','href'=>null,'tone'=>'','icon'=>'members'])
@php($path = match($icon) {
    'payments'=>'M3 5h18v14H3z M3 10h18 M7 15h4',
    'renewals'=>'M20 7v5h-5 M4 17v-5h5m10-3a8 8 0 0 0-13-3m-1 9a8 8 0 0 0 13 3',
    'clock'=>'M21 12a9 9 0 1 0-18 0 9 9 0 0 0 18 0z M12 7v5l3 2',
    'check'=>'m5 12 4 4L19 6',
    default=>'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M16 7a4 4 0 0 1 0 8m6 6v-2a4 4 0 0 0-3-4 M13 8a4 4 0 1 0-8 0 4 4 0 0 0 8 0',
})
<div class="card stat"><div class="stat-head"><span class="mark {{ $tone }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg></span>@if($href)<a href="{{ $href }}" aria-label="View {{ $label }}">↗</a>@endif</div><span>{{ $label }}</span><strong>{{ $value }}</strong></div>