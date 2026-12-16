<?php

namespace App\Jobs;

use App\Models\ReminderLog;
use App\Services\GymSettings;
use App\Services\ReminderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

class SendRenewalReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 30;

    public function __construct(public int $reminderId) {}

    public function handle(GymSettings $settings, ReminderService $service): void
    {
        $log = DB::transaction(function () {
            $log = ReminderLog::lockForUpdate()->find($this->reminderId);
            if (!$log || $log->status !== 'Pending' || $log->scheduled_at > now('UTC')->toDateTimeString()) {
                return null;
            }
            $log->update(['status' => 'Processing', 'attempts' => $log->attempts + 1]);

            return $log->load(['member', 'membership.member']);
        });
        if (!$log) {
            return;
        }
        $configuration = array_replace($settings->all(), ['channel' => $log->channel]);
        if (!$configuration['reminders_enabled'] || !$service->eligible($log->membership)) {
            $result = ['status' => 'Skipped', 'failure_reason' => 'Consent, membership or reminder settings changed.'];
        } elseif (!$service->configured($configuration)) {
            $result = ['status' => 'Failed', 'failure_reason' => 'Messaging provider is incomplete.'];
        } else {
            try {
                $result = $service->send($log, $configuration);
            } catch (ConnectionException) {
                $result = ['status' => 'Failed', 'failure_reason' => 'Unconfirmed provider outcome: connection interrupted.'];
            }
        }

        if ($log->attempts < 3 && ($result['failure_reason'] ?? '') === 'Provider rate limited the request.') {
            $result['status'] = 'Pending';
            $result['scheduled_at'] = now('UTC')->addMinutes(5 * $log->attempts);
        }
        ReminderLog::whereKey($log->id)->where('status', 'Processing')->update($result);
    }
}
