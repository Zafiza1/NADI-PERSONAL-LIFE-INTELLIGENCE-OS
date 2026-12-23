<?php

return [
    'allow_registration' => (bool) env('NADI_ALLOW_REGISTRATION', false),
    'default_task_minutes' => 60, // assumed when a task has no estimate; always reported to the user
    'ai' => [
        'timeout' => (int) env('AI_TIMEOUT', 120),
        'ollama' => ['url' => env('OLLAMA_URL', 'http://127.0.0.1:11434'), 'model' => env('OLLAMA_MODEL', 'qwen2.5:3b')],
        'external' => ['url' => env('AI_EXTERNAL_URL'), 'model' => env('AI_EXTERNAL_MODEL'), 'key' => env('AI_EXTERNAL_KEY')],
    ],
];
