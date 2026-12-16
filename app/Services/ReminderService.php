<?php

namespace App\Services;

use App\Jobs\SendRenewalReminder;
use App\Models\Membership;
use App\Models\ReminderLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ReminderService
{
    public function __construct(private GymSettings $settings) {}

    public function eligible(Membership $period): bool
    {
        return !$period->member->archived_at
            && $period->member->messaging_consent
            && preg_match('/^\+?[1-9][0-9]{7,14}$/', $period->member->mobile_number)
            && !$period->member->memberships()->where('start_date', '>', $period->expiry_date)->exists();
    }

    public function phone(string $number): string
    {
        return str_starts_with($number, '+') ? $number : '+'.(strlen($number) === 10 ? '91' : '').$number;
    }

    public function message(Membership $period, array $settings): string
    {
        $values = $this->placeholders($period, $settings);

        return strtr($settings['template'], array_combine(
            ['{member}', '{gym}', '{plan}', '{expiry}', '{days}', '{amount}', '{contact}'], $values
        ));
    }

    private function placeholders(Membership $period, array $settings): array
    {
        return [
            $period->member->full_name, $settings['gym_name'], $period->plan_name_snapshot,
            CarbonImmutable::parse($period->expiry_date)->format('j F Y'),
            (string) (int) today($settings['timezone'])->diffInDays($period->expiry_date),
            $period->agreed_fees.' '.$settings['currency'], $settings['contact'] ?: 'the gym',
        ];
    }

    public function configured(array $settings): bool
    {
        return match ($settings['channel']) {
            'mock' => app()->environment('local', 'testing'),
            'sms' => !in_array(null, config('gym.sms'), true) && !in_array('', config('gym.sms'), true),
            'whatsapp' => filled($settings['provider_template']) && filled(config('gym.whatsapp.version'))
                && filled(config('gym.whatsapp.phone_id')) && filled(config('gym.whatsapp.token')),
            default => false,
        };
    }

    public function schedule(): int
    {
        $settings = $this->settings->all();
        $local = now($settings['timezone']);
        if (!$settings['reminders_enabled'] || !$this->configured($settings) || $local->format('H:i') < $settings['send_time']) {
            return 0;
        }

        $count = 0;
        foreach (array_unique(explode(',', $settings['offsets'])) as $offset) {
            $expiry = $local->copy()->addDays((int) $offset)->toDateString();
            $periods = Membership::with('member')->where('expiry_date', $expiry)
                ->where('start_date', '<=', $local->toDateString())
                ->whereHas('member', fn ($q) => $q->whereNull('archived_at')->where('messaging_consent', true));
            foreach ($periods->lazyById() as $period) {
                if (!$this->eligible($period)) {
                    continue;
                }
                $log = ReminderLog::firstOrCreate(['idempotency_key' => 'expiry:'.$period->id.':'.(int) $offset], [
                    'member_id' => $period->member_id, 'membership_id' => $period->id,
                    'reminder_type' => 'Expiry '.(int) $offset, 'channel' => $settings['channel'],
                    'scheduled_at' => $local->copy()->setTimeFromTimeString($settings['send_time'])->utc(),
                    'status' => 'Pending', 'message_content' => $this->message($period, $settings),
                ]);
                $count += (int) $log->wasRecentlyCreated;
            }
        }
        ReminderLog::where('status', 'Pending')->where('channel', '!=', 'manual')->where('scheduled_at', '<=', now('UTC'))->lazyById()
            ->each(fn ($log) => SendRenewalReminder::dispatch($log->id));

        return $count;
    }

    public function send(ReminderLog $log, array $settings): array
    {
        if ($log->channel === 'mock') {
            return ['status' => 'Accepted', 'provider_message_id' => 'mock-'.Str::uuid(), 'sent_at' => now('UTC')];
        }
        $phone = $this->phone($log->member->mobile_number);
        if ($log->channel === 'sms') {
            $sms = config('gym.sms');
            $response = Http::asForm()->withBasicAuth($sms['sid'], $sms['token'])->timeout(12)
                ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sms['sid'].'/Messages.json', [
                    'From' => $sms['from'], 'To' => $phone, 'Body' => $log->message_content,
                ]);
            $id = $response->json('sid');
        } else {
            $whatsapp = config('gym.whatsapp');
            $response = Http::withToken($whatsapp['token'])->timeout(12)->post(
                'https://graph.facebook.com/'.$whatsapp['version'].'/'.$whatsapp['phone_id'].'/messages',
                ['messaging_product' => 'whatsapp', 'to' => ltrim($phone, '+'), 'type' => 'template',
                    'biz_opaque_callback_data' => $log->idempotency_key,
                    'template' => [
                        'name' => $settings['provider_template'], 'language' => ['code' => $settings['language']],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => array_map(fn ($text) => ['type' => 'text', 'text' => $text], $this->placeholders($log->membership, $settings)),
                        ]],
                    ],
                ]
            );
            $id = $response->json('messages.0.id');
        }
        if ($response->successful() && is_string($id) && $id !== '') {
            return ['status' => 'Accepted', 'provider_message_id' => $id, 'sent_at' => now('UTC'), 'failure_reason' => null];
        }
        if ($response->status() === 429) {
            return ['status' => 'Failed', 'failure_reason' => 'Provider rate limited the request.'];
        }
        $knownRejection = $response->clientError() && $response->status() !== 408;

        return ['status' => 'Failed', 'failure_reason' => ($knownRejection ? 'Provider rejected request: HTTP ' : 'Unconfirmed provider outcome: HTTP ').$response->status()];
    }
}
