<?php

return [
    'trocr' => [
        'enabled' => (bool) env('OCR_TROCR_ENABLED', false),
        'python' => env('OCR_TROCR_PYTHON', storage_path('ai/trocr/venv/'.(PHP_OS_FAMILY === 'Windows' ? 'Scripts/python.exe' : 'bin/python'))),
        'model_directory' => env('OCR_TROCR_MODEL_DIRECTORY', storage_path('ai/trocr/model')),
        'timeout' => 210,
        'threads' => 2,
    ],
];
