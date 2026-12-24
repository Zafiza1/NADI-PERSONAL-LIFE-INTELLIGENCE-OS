<?php

return [
    'allow_registration' => (bool) env('NADI_ALLOW_REGISTRATION', false),
    'default_task_minutes' => 60, // assumed when a task has no estimate; always reported to the user
    // Web Push identity of this server; create a pair with "php artisan nadi:push-keys".
    'push' => [
        'public_key' => env('VAPID_PUBLIC_KEY'), 'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT') ?: (str_starts_with((string) env('APP_URL'), 'https://') ? env('APP_URL') : 'mailto:nadi@example.com'),
    ],
    'ai' => [
        'timeout' => (int) env('AI_TIMEOUT', 120),
        'ollama' => ['url' => env('OLLAMA_URL', 'http://127.0.0.1:11434'), 'model' => env('OLLAMA_MODEL', 'qwen2.5:3b')],
        'external' => ['url' => env('AI_EXTERNAL_URL'), 'model' => env('AI_EXTERNAL_MODEL'), 'key' => env('AI_EXTERNAL_KEY')],
    ],
];
