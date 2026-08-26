<?php

namespace App\Console\Commands;

use App\Services\OpenAIService;
use Illuminate\Console\Command;

class TestOpenAI extends Command
{
    protected $signature = 'test:open-ai';

    protected $description = 'Test OpenAI API connection and embeddings';

    public function handle(OpenAIService $openAI): int
    {
        $this->info('Testing OpenAI embedding...');

        try {
            $embedding = $openAI->generateEmbedding(
                'Laravel is a PHP framework for building web applications.'
            );

            $this->info('Embedding generated successfully.');
            $this->info('Dimensions: ' . count($embedding));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('OpenAI request failed.');
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}