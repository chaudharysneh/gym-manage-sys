@if($member->messaging_consent && !$member->archived_at)<form method="post" action="{{ route('reminders.manual',$member) }}">@csrf<button class="button compact">Send reminder</button></form>@endif
