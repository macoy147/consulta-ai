<?php

return [
    'enabled' => (bool) env('SESSION_TRANSCRIPTION_ENABLED', false),
    'python' => env('SESSION_TRANSCRIPTION_PYTHON', storage_path('ai/trocr/venv/'.(PHP_OS_FAMILY === 'Windows' ? 'Scripts/python.exe' : 'bin/python'))),
    'model_directory' => env('SESSION_TRANSCRIPTION_MODEL_DIRECTORY', storage_path('ai/transcription/model')),
    'manifest' => env('SESSION_TRANSCRIPTION_MANIFEST', storage_path('ai/transcription/model-manifest.json')),
    'timeout' => 210,
    'threads' => 2,
];
