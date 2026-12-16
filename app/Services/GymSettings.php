<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class GymSettings
{
    public function all(): array
    {
        return DB::table('settings')->pluck('value', 'key')->all() + [
            'gym_name' => 'Evergreen Gym', 'contact' => '', 'gym_email' => '', 'address' => '',
            'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'threshold' => '7',
            'reminders_enabled' => '0', 'offsets' => '7,3,1,0', 'send_time' => '09:00',
            'channel' => 'whatsapp', 'logo' => '', 'provider_template' => '', 'language' => 'en',
            'template' => 'Hi {member}, your {plan} membership at {gym} expires on {expiry}. Please contact us at {contact} to renew.',
        ];
    }

    public function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            foreach ($values as $key => $value) {
                DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
            }
        });
    }
}
