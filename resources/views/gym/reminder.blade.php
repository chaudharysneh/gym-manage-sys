<section class="card panel stack"><div class="panel-head"><h2>{{ $reminder->member->full_name }}</h2>@include('gym.badge',['status'=>$reminder->status])</div>
<p>{{ ucfirst($reminder->channel) }} · {{ $reminder->scheduled_at }} UTC</p><p style="white-space:pre-wrap">{{ $reminder->message_content }}</p>
@if($reminder->failure_reason)<p>{{ $reminder->failure_reason }}</p>@endif
<div class="actions form-actions">@if($reminder->channel==='manual' && $reminder->member->messaging_consent && !$reminder->member->archived_at)
@php($phone=app(\App\Services\ReminderService::class)->phone($reminder->member->mobile_number))
<a class="button primary" href="https://wa.me/{{ ltrim($phone,'+') }}?text={{ rawurlencode($reminder->message_content) }}" target="_blank" rel="noopener noreferrer">Open WhatsApp draft</a>
@elseif($reminder->status==='Failed' && !$reminder->provider_message_id && !str_starts_with($reminder->failure_reason??'','Unconfirmed'))
<form method="post" action="{{ route('reminders.retry',$reminder) }}">@csrf<button class="button primary">Retry reminder</button></form>@endif
<a class="button" href="{{ route('reminders.index') }}">Back to reminders</a></div></section>