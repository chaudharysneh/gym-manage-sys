<section class="card panel"><form class="stack" data-enrollment method="post" action="{{ route('members.renew.store',$member) }}">@csrf
<h2>{{ $member->full_name }}</h2><p class="muted">{{ $latest?->plan_name_snapshot }} · Latest expiry {{ $latest?->expiry_date ?? '—' }} · Outstanding {{ $money($balance) }}</p>
@include('gym.enrollment-fields')
<div class="actions form-actions"><button class="button primary">Renew membership</button><a class="button" href="{{ route('members.show',$member) }}">Cancel</a></div></form></section>