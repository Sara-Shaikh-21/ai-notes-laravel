<?php

namespace App\Services;

interface SummarizerInterface
{
    /**
     * Produce a short summary of the given text.
     *
     * @param string $text
     * @param int $maxTokens
     * @return string
     */
    public function summarize(string $text, int $maxTokens = 200): string;
}
