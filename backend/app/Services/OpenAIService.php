<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use OpenAI;
use OpenAI\Client;
use RuntimeException;
use Throwable;

class OpenAIService
{
    private Client $client;

    /**
     * Rough character cap to keep requests within model context limits
     * and avoid runaway API costs on very large notes.
     */
    private const MAX_INPUT_CHARS = 12000;

    public function __construct()
    {
        $apiKey = config('services.openai.api_key');

        if (! $apiKey) {
            throw new RuntimeException('OpenAI API key is not configured. Set OPENAI_API_KEY in your .env file.');
        }

        $this->client = OpenAI::client($apiKey);
    }

    /**
     * Generate a vector embedding for the given text.
     *
     * @return array<int, float>
     *
     * @throws RuntimeException if the OpenAI request fails
     */
    public function generateEmbedding(string $text): array
    {
        $text = $this->truncate($text);

        try {
            $response = $this->client->embeddings()->create([
                'model' => 'text-embedding-3-small',
                'input' => $text,
            ]);

            return $response->embeddings[0]->embedding;
        } catch (Throwable $e) {
            Log::warning('OpenAI embedding generation failed', ['error' => $e->getMessage()]);

            throw new RuntimeException('Failed to generate embedding: '.$e->getMessage(), previous: $e);
        }
    }

    /**
     * Generate a short summary of the given note content.
     *
     * @throws RuntimeException if the OpenAI request fails
     */
    public function generateSummary(string $content): string
    {
        $content = $this->truncate($content);

        try {
            $response = $this->client->chat()->create([
                'model' => 'gpt-4o-mini',
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You summarize notes clearly and concisely in 2-3 sentences. Return only the summary, with no preamble.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $content,
                    ],
                ],
                'temperature' => 0.3,
                'max_tokens' => 200,
            ]);

            return trim($response->choices[0]->message->content);
        } catch (Throwable $e) {
            Log::warning('OpenAI summary generation failed', ['error' => $e->getMessage()]);

            throw new RuntimeException('Failed to generate summary: '.$e->getMessage(), previous: $e);
        }
    }

    private function truncate(string $text): string
    {
        return mb_substr($text, 0, self::MAX_INPUT_CHARS);
    }
}
