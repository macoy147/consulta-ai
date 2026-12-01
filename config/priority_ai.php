<?php

return [
    // Enable only after the additive migration and private-runtime checks pass.
    'enabled' => (bool) env('PRIORITY_AI_ENABLED', false),
    'python' => env('PRIORITY_AI_PYTHON', PHP_OS_FAMILY === 'Windows' ? storage_path('ai/priority/venv/Scripts/python.exe') : '/usr/bin/python3'),
    'url' => env('PRIORITY_AI_URL', 'http://127.0.0.1:11438'),
    'model' => env('PRIORITY_AI_MODEL', 'qwen3:4b-instruct'),
    'timeout' => (int) env('PRIORITY_AI_TIMEOUT', 600),
];
