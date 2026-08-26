<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class MistralSummarizer implements SummarizerInterface
{
    protected array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    public function summarize(string $text, int $maxTokens = 200): string
    {
        $apiKey = $this->config['api_key'] ?? null;
        $apiBase = rtrim($this->config['api_base'] ?? 'https://api.mistral.ai', '/');
        $model = $this->config['model'] ?? 'mistral-instruct';

        if (empty($apiKey)) {
            throw new \RuntimeException('MISTRAL API key is not configured (MISTRAL_API_KEY).');
        }

        $response = Http::timeout(30)
            ->withToken($apiKey)
            ->acceptJson()
            ->post($apiBase.'/v1/chat/completions', [
                'model' => $model,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You summarize notes clearly and concisely in 2-3 sentences. Return only the summary, with no preamble.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $text,
                    ],
                ],
                'temperature' => 0.3,
                'max_tokens' => $maxTokens,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('Mistral summarization request failed: ' . $response->status() . ' ' . $response->body());
        }

        $summary = $response->json('choices.0.message.content');

        if (! is_string($summary) || trim($summary) === '') {
            throw new \RuntimeException('Mistral summarization response did not contain a summary.');
        }

        return trim($summary);
    }
}
