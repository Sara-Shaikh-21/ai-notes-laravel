<?php

return [
    /*
    |--------------------------------------------------------------------------
    | AI / LLM Configuration
    |--------------------------------------------------------------------------
    |
    | Configure which provider to use for summarization and any provider
    | specific options. The MISTRAL provider supports calling a configurable
    | base URL so you can point to Mistral's hosted API. For quick testing
    | you can also use Hugging Face inference by setting provider => 'huggingface'.
    |
    */

    'summarizer' => [
        // provider: 'mistral' | 'huggingface'
        'provider' => env('AI_SUMMARIZER_PROVIDER', 'mistral'),

        // Config for the native Mistral provider
        'mistral' => [
            'api_key' => env('MISTRAL_API_KEY'),
            'api_base' => env('MISTRAL_API_BASE', 'https://api.mistral.ai'),
            'model' => env('MISTRAL_MODEL', 'mistral-small-latest'),
        ],

        // Config for Hugging Face inference API (optional fallback)
        'huggingface' => [
            'api_key' => env('HF_API_KEY'),
            'model' => env('HF_MODEL', 'mistral-instruct'),
        ],

        // Default max tokens to request from the provider
        'max_tokens' => (int) env('AI_SUMMARY_MAX_TOKENS', 256),
    ],
];
