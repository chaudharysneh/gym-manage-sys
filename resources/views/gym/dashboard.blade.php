<div class="dashboard-grid">
<section class="hero"><span class="hero-label">Membership renewals</span><h2>{{ $stats['Expiring Soon'] }} {{ Str::plural('membership',$stats['Expiring Soon']) }} expiring soon</h2><p>Review memberships ending in the next {{ $settings['threshold'] }} days.</p><a class="button lime" href="{{ route('members.index',['status'=>'Expiring Soon']) }}">Review expiring memberships ↗</a></section>
<div class="card stat collection"><div class="stat-head"><span class="mark"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18v14H3z M3 10h18 M7 15h4"/></svg></span><a href="{{ route('payments.index',['from'=>today()->startOfMonth()->toDateString(),'to'=>today()->toDateString()]) }}" aria-label="View monthly payments">↗</a></div><span>Collections this month</span><strong>{{ $money($monthly) }}</strong><small>{{ today()->format('F Y') }}</small></div>
<section class="stats" aria-label="Membership summary">
<x-gym-stat label="Total members" :value="$total" :href="route('members.index')"/>
@foreach($stats as $status=>$number)<x-gym-stat :label="$status" :value="$number" :href="route('members.index',['status'=>$status])" :icon="['check','renewals','clock'][$loop->index]" :tone="$loop->index===1?'gold':($loop->index===2?'rose':'')"/>@endforeach
</section>
<x-gym-stat label="Outstanding payments" :value="$money($outstanding)" :href="route('payments.index').'#outstanding'" tone="gold" icon="payments"/>
<section class="card panel"><div class="panel-head"><div><h2>Revenue overview</h2><p class="muted">Recorded membership payments</p></div>
<form class="actions"><select name="range" aria-label="Revenue period">@foreach(['month'=>'This month','last'=>'Last month','3'=>'Last 3 months','6'=>'Last 6 months','year'=>'This year'] as $key=>$label)<option value="{{ $key }}" @selected($range==$key)>{{ $label }}</option>@endforeach</select><button class="button compact">Apply</button></form></div>
<strong class="chart-total">{{ $money(array_sum($trend)) }}</strong>
<div class="chart" data-chart='@json($trend, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT)' data-currency="{{ $currency }}"><canvas role="img" aria-label="Revenue over time"></canvas></div>
<details><summary>View revenue data</summary><div class="table-wrap"><table><thead><tr><th>Period</th><th>Collections</th></tr></thead><tbody>@foreach($trend as $label=>$amount)<tr><td>{{ $label }}</td><td>{{ $money($amount) }}</td></tr>@endforeach</tbody></table></div></details></section>
<section class="card panel"><h2>Membership overview</h2>
@php($count=array_sum($stats))
@php($first=$count?100*$stats['Active']/$count:0)
@php($second=$count?100*($stats['Active']+$stats['Expiring Soon'])/$count:0)
<div class="donut" style="--first:{{ $first }}%;--second:{{ $second }}%;--end:{{ $count?100:0 }}%"><div><strong>{{ $count }}</strong><small>Memberships</small></div></div>
<div class="legend">@foreach($stats as $label=>$number)<div><i class="dot dot-{{ $loop->index }}"></i>{{ $label }}<strong>{{ $number }}</strong></div>@endforeach</div></section>
<section class="card panel"><div class="panel-head"><h2>Upcoming renewals</h2><a class="text-link" href="{{ route('renewals.index') }}">View all</a></div><div class="table-wrap"><table><thead><tr><th>Member</th><th>Plan</th><th>Expiry</th><th>Actions</th></tr></thead><tbody>
@forelse($upcoming as $member)<tr><td><a href="{{ route('members.show',$member) }}"><strong>{{ $member->full_name }}</strong></a><small>{{ $member->mobile_number }}</small></td><td>{{ $member->currentMembership->plan_name_snapshot }}</td><td>{{ $member->currentMembership->expiry_date }}<small>{{ (int)today()->diffInDays($member->currentMembership->expiry_date) }} days remaining</small></td><td><div class="actions"><a class="button compact" href="{{ route('members.renew',$member) }}">Renew</a>@include('gym.manual-action')</div></td></tr>
@empty<tr><td colspan="4" class="muted">No memberships are expiring soon.</td></tr>@endforelse</tbody></table></div></section>
<section class="card panel"><div class="panel-head"><h2>Recent payments</h2><a class="text-link" href="{{ route('payments.index') }}">View all</a></div>
@forelse($recent as $payment)<div class="recent"><span class="mark"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18v14H3z M3 10h18 M7 15h4"/></svg></span><div><a href="{{ route('members.show',$payment->member) }}"><strong>{{ $payment->member->full_name }}</strong></a><small>{{ $payment->payment_method }} · {{ $payment->payment_date }}</small></div><strong>{{ $money($minor($payment->amount)) }}</strong></div>
@empty<p class="muted">No payments recorded yet.</p>@endforelse
<div class="actions section-gap"><a class="button compact" href="{{ route('payments.create') }}">Record payment</a><a class="button compact" href="{{ route('renewals.index') }}">Renew membership</a></div></section></div>
