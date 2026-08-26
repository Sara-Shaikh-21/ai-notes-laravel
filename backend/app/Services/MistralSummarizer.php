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

    /**
     * Attempt to call a Mistral-compatible inference endpoint.
     * This implementation is intentionally tolerant: it POSTs to {api_base}/v1/models/{model}/infer
     * with a simple payload. Many hosting providers (and Mistral's hosted API) accept
     * a JSON payload with "inputs". If the provider you use requires a different
     * shape, update the MISTRAL_API_BASE or adjust this class accordingly.
     *
     * @param string $text
     * @param int $maxTokens
     * @return string
     */
    public function summarize(string $text, int $maxTokens = 200): string
    {
        $apiKey = $this->config['api_key'] ?? null;
        $apiBase = rtrim($this->config['api_base'] ?? 'https://api.mistral.ai', '/');
        $model = $this->config['model'] ?? 'mistral-instruct';

        if (empty($apiKey)) {
            throw new \RuntimeException('MISTRAL API key is not configured (MISTRAL_API_KEY).');
        }

        $prompt = "Summarize the following text in a concise paragraph:\n\n" . $text;

        $url = sprintf('%s/v1/models/%s/infer', $apiBase, $model);

        // Build a permissive payload commonly accepted by inference APIs.
        $payload = [
            'inputs' => $prompt,
            'parameters' => [
                'max_new_tokens' => $maxTokens,
                // additional options can go here
            ],
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $apiKey,
            'Accept' => 'application/json',
        ])->post($url, $payload);

        if (! $response->successful()) {
            throw new \RuntimeException('Mistral summarization request failed: ' . $response->status() . ' ' . $response->body());
        }

        $body = $response->json();

        // Try to extract a generated text from a few common response shapes.
        if (is_array($body)) {
            // HF-style: [{"generated_text":"..."}]
            if (isset($body[0]['generated_text'])) {
                return trim($body[0]['generated_text']);
            }

            // Mistral/other style: {"results": [{"content":"..."}]}
            if (isset($body['results'][0]['content'])) {
                return trim($body['results'][0]['content']);
            }

            // Some endpoints return {"outputs": [{"text":"..."}]}
            if (isset($body['outputs'][0]['text'])) {
                return trim($body['outputs'][0]['text']);
            }

            // Attempt to stringify the first scalar in the body
            foreach ($body as $item) {
                if (is_string($item)) {
                    return trim($item);
                }
                if (is_array($item) && isset($item['text'])) {
                    return trim($item['text']);
                }
            }
        }

        // Fallback: return whole response body as string
        return trim($response->body());
    }
}
