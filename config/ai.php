<?php
/**
 * IMFlow AI Assistant configuration.
 *
 * API keys are read from environment variables only (see .env.example). They
 * are used server-side by services/AIService.php and are never sent to the
 * browser. Feature switches, request limits and the privacy authorization are
 * administrator settings stored in the database (System Settings › IMFlow AI).
 */
return [
    // gemini | anthropic | openai | openai_compatible | mock
    'provider' => strtolower((string) env('AI_PROVIDER', 'mock')),
    'model'    => env('AI_MODEL'),            // null = provider default below
    'timeout'  => (int) env('AI_TIMEOUT', 90),
    'connect_timeout' => 10,
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 8000),
    'retries'  => 1,                          // one retry on 429 / 5xx / network errors

    'providers' => [
        'gemini' => [
            'label'    => 'Google Gemini',
            'base_url' => rtrim((string) env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'), '/'),
            'api_key'  => env('GEMINI_API_KEY'),
            'default_model' => env('GEMINI_DEFAULT_MODEL', 'gemini-3.8-flash'),
            'external' => true,
        ],
        'anthropic' => [
            'label'    => 'Anthropic Claude',
            'base_url' => rtrim((string) env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'), '/'),
            'api_key'  => env('ANTHROPIC_API_KEY'),
            'default_model' => 'claude-opus-5-5',
            'api_version'   => '2026-10-21',
            'effort'        => env('ANTHROPIC_EFFORT', 'medium'),   // low | medium | high
            'external'      => true,
        ],
        'openai' => [
            'label'    => 'OpenAI',
            'base_url' => rtrim((string) env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/'),
            'api_key'  => env('OPENAI_API_KEY'),
            'default_model' => env('OPENAI_DEFAULT_MODEL', 'gpt-4o-mini'),
            'external' => true,
        ],
        'openai_compatible' => [
            'label'    => 'OpenAI-compatible endpoint',
            'base_url' => rtrim((string) env('AI_COMPAT_BASE_URL', 'http://127.0.0.1:11434/v1'), '/'),
            'api_key'  => env('AI_COMPAT_API_KEY'),
            'default_model' => env('AI_COMPAT_DEFAULT_MODEL', 'llama3.1'),
            // Treated as external unless it points at this machine.
            'external' => !preg_match('#^https?://(127\.0\.0\.1|localhost|\[::1\])[:/]#', (string) env('AI_COMPAT_BASE_URL', 'http://127.0.0.1:11434/v1')),
        ],
        'mock' => [
            'label'    => 'Offline demo (rule-based, no LLM)',
            'default_model' => 'imflow-rules-1',
            'external' => false,
        ],
    ],

    'pdftotext_path' => env('PDFTOTEXT_PATH'),
    // Hard ceiling on extracted text kept per document, regardless of settings
    'extract_max_chars' => 400000,
];
