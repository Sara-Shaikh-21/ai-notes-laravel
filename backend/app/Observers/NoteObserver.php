<?php

namespace App\Observers;

use App\Models\Note;
use App\Services\OpenAIService;
use Illuminate\Support\Facades\Log;
use Throwable;

class NoteObserver
{
    public function __construct(private readonly OpenAIService $openAI)
    {
    }

    /**
     * Generate and store an embedding whenever a note's title or content
     * changes. Failures are logged but never block the save — semantic
     * search simply skips notes without an embedding yet.
     */
    public function saving(Note $note): void
    {
        if (! $note->isDirty(['title', 'content'])) {
            return;
        }

        try {
            $text = trim($note->title."\n".$note->content);
            $note->embedding = $this->openAI->generateEmbedding($text);

            // Content changed, so any cached summary is stale.
            $note->summary = null;
        } catch (Throwable $e) {
            Log::warning('Skipping embedding update for note; OpenAI call failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
