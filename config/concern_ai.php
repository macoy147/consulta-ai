<?php

return [
    'enabled' => (bool) env('CONCERN_AI_ENABLED', false),
    'profile' => env('CONCERN_AI_PROFILE', 'routing-v1'),
    'python' => env('CONCERN_AI_PYTHON', storage_path('ai/trocr/venv/'.(PHP_OS_FAMILY === 'Windows' ? 'Scripts/python.exe' : 'bin/python'))),
    'model_directory' => env('CONCERN_AI_MODEL_DIRECTORY', storage_path('ai/concern')),
    'timeout' => 120,
    'threads' => 2,
];
