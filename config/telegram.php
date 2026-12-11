<?php

return [
    'enabled' => env('TELEGRAM_ENABLED', true),
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'chat_id' => env('TELEGRAM_CHAT_ID'),
    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    'polling' => env('TELEGRAM_POLLING', false),
];
