<?php

namespace App\Http\Controllers;

use App\Jobs\SendRenewalReminder;
use App\Models\Member;
use App\Models\ReminderLog;
use App\Services\GymSettings;
use App\Services\ReminderService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ReminderController extends Controller
{
    public function __construct(private GymSettings $settings, private ReminderService $service) {}

    public function index(Request $request)
    {
        $filters = $request->validate(['status' => 'nullable|string|max:30', 'channel' => 'nullable|string|max:20', 'date' => 'nullable|date_format:Y-m-d']);
        $settings = $this->settings->all();
        $items = ReminderLog::with('member')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('channel', $channel))
            ->when($filters['date'] ?? null, fn ($q, $date) => $q->whereDate('scheduled_at', $date))
            ->latest('scheduled_at')->paginate(15)->withQueryString();

        return view('gym', ['page' => 'reminders', 'settings' => $settings, 'items' => $items, 'configured' => $this->service->configured($settings)]);
    }

    public function show(ReminderLog $reminder)
    {
        return view('gym', ['page' => 'reminder', 'settings' => $this->settings->all(), 'reminder' => $reminder]);
    }

    public function manual(Member $member)
    {
        $period = $member->effective;
        if (!$period || !$member->messaging_consent || $member->archived_at) {
            return back()->withErrors(['reminder' => 'An unarchived member with messaging consent and a membership is required.']);
        }
        $reminder = ReminderLog::create([
            'member_id' => $member->id, 'membership_id' => $period->id,
            'reminder_type' => 'Manual', 'channel' => 'manual', 'scheduled_at' => now('UTC'),
            'status' => 'Pending', 'message_content' => $this->service->message($period, $this->settings->all()),
            'idempotency_key' => 'manual:'.Str::uuid(),
        ]);

        return redirect()->route('reminders.show', $reminder);
    }

    public function retry(ReminderLog $reminder)
    {
        if ($reminder->channel === 'manual' || $reminder->provider_message_id || str_starts_with($reminder->failure_reason ?? '', 'Unconfirmed')) {
            return back()->withErrors(['reminder' => 'Check the provider outcome before sending again.']);
        }
        $updated = ReminderLog::whereKey($reminder->id)->where('status', 'Failed')->update([
            'status' => 'Pending', 'scheduled_at' => now('UTC'), 'failure_reason' => null, 'attempts' => 0,
        ]);
        if ($updated) {
            SendRenewalReminder::dispatch($reminder->id);
        }

        return back()->with('status', $updated ? 'Reminder queued.' : 'Only failed reminders can be retried.');
    }

    public function verify(Request $request)
    {
        $expected = config('gym.whatsapp.verify');
        abort_unless(filled($expected) && $request->query('hub_mode') === 'subscribe'
            && hash_equals($expected, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'));
    }

    public function webhook(Request $request)
    {
        $secret = config('gym.whatsapp.secret');
        abort_unless(filled($secret) && hash_equals(
            'sha256='.hash_hmac('sha256', $request->getContent(), $secret),
            (string) $request->header('X-Hub-Signature-256')
        ), 403);

        foreach ($request->json('entry', []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                foreach ($change['value']['statuses'] ?? [] as $status) {
                    $id = $status['id'] ?? null;
                    if (!$id) {
                        continue;
                    }
                    $query = ReminderLog::where('channel', 'whatsapp')->where(function ($query) use ($id, $status) {
                        $query->where('provider_message_id', $id);
                        if (!empty($status['biz_opaque_callback_data'])) {
                            $query->orWhere('idempotency_key', $status['biz_opaque_callback_data']);
                        }
                    });
                    if (in_array($status['status'] ?? '', ['delivered', 'read'], true)) {
                        $query->where('status', '!=', 'Delivered')->update([
                            'status' => 'Delivered', 'delivered_at' => now('UTC'), 'sent_at' => now('UTC'),
                            'provider_message_id' => $id, 'failure_reason' => null,
                        ]);
                    } elseif (($status['status'] ?? '') === 'failed') {
                        $query->whereIn('status', ['Processing', 'Accepted'])->update([
                            'status' => 'Failed', 'provider_message_id' => $id, 'failure_reason' => 'Provider reported delivery failure.',
                        ]);
                    }
                }
            }
        }

        return response()->noContent();
    }
}
