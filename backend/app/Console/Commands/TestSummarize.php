<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\SummarizerInterface;

class TestSummarize extends Command
{
    protected $signature = 'ai:test-summarize {text* : The text to summarize (wrap in quotes) } {--max=200 : Max tokens for summary}';
    protected $description = 'Quick command to test the configured summarizer.';

    public function handle(SummarizerInterface $summarizer): int
    {
        $text = implode(' ', $this->argument('text'));
        $max = (int) $this->option('max');

        $this->info('Calling summarizer (provider: ' . config('ai.summarizer.provider') . ')...');

        try {
            $summary = $summarizer->summarize($text, $max);
        } catch (\Throwable $e) {
            $this->error('Summarization failed: ' . $e->getMessage());
            return 1;
        }

        $this->line('--- Summary ---');
        $this->line($summary);
        $this->line('--- End ---');

        return 0;
    }
}
