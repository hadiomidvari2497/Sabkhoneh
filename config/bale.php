<?php
return [
    'bot_token' => env('BALE_BOT_TOKEN'),
    'bot_username' => env('BALE_BOT_USERNAME', 'sabkhoneh_bot'),
    // Bale documents URL-only webhook registration, so the callback uses an unguessable secret path.
    'webhook_secret' => env('BALE_WEBHOOK_SECRET'),
    'link_ttl_minutes' => 10,
    'request_timeout' => 10,
];
