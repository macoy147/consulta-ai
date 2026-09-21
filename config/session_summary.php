<?php

return [
    'enabled' => (bool) env('SESSION_SUMMARY_ENABLED', false),
    'python' => env('SESSION_SUMMARY_PYTHON', storage_path('ai/trocr/venv/'.(PHP_OS_FAMILY === 'Windows' ? 'Scripts/python.exe' : 'bin/python'))),
    'runtime_directory' => env('SESSION_SUMMARY_RUNTIME_DIRECTORY', storage_path('ai/summary/qwen3-4b')),
    'timeout' => 120,
    'threads' => 4,
];
