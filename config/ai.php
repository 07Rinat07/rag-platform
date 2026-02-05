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
    'rag' => [
        'top_k' => (int) env('RAG_TOP_K', 5),
        'cache_ttl_seconds' => (int) env('RAG_CACHE_TTL_SECONDS', 120),
        'max_context_chars' => (int) env('RAG_MAX_CONTEXT_CHARS', 12000),
        'system_prompt' => env(
            'RAG_SYSTEM_PROMPT',
            'You are a helpful assistant. Answer using the provided context. If context is insufficient, say so clearly.'
        ),
    ],
];
