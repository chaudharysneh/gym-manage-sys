<?php

return [
    'whatsapp' => [
        'version' => env('WHATSAPP_API_VERSION'),
        'phone_id' => env('WHATSAPP_PHONE_ID'),
        'token' => env('WHATSAPP_TOKEN'),
        'secret' => env('WHATSAPP_APP_SECRET'),
        'verify' => env('WHATSAPP_VERIFY_TOKEN'),
    ],
    'sms' => [
        'sid' => env('TWILIO_ACCOUNT_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM'),
    ],
    'demo_password' => env('GYM_DEMO_PASSWORD'),
];
