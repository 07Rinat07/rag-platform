<?php

declare(strict_types=1);

return [
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'embedding_model' => env('OPENAI_EMBEDDING_MODEL', 'text-embedding-3-small'),
        'chat_model' => env('OPENAI_CHAT_MODEL', 'gpt-4o-mini'),
        'vector_dimensions' => env('OPENAI_VECTOR_DIMENSIONS'),
        'timeout' => (float) env('OPENAI_TIMEOUT', 30),
        'connect_timeout' => (float) env('OPENAI_CONNECT_TIMEOUT', 10),
        'retries' => (int) env('OPENAI_RETRIES', 2),
        'retry_sleep_ms' => (int) env('OPENAI_RETRY_SLEEP_MS', 250),
    ],
];
