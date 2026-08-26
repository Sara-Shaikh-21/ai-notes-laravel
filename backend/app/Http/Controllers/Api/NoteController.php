<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchNotesRequest;
use App\Http\Requests\StoreNoteRequest;
use App\Http\Requests\UpdateNoteRequest;
use App\Models\Note;
use App\Services\OpenAIService;
use App\Services\SummarizerInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class NoteController extends Controller
{
    /**
     * GET /api/notes
     * Paginated list of notes, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        $limit = min((int) $request->query('limit', 10), 100);

        $notes = Note::latest()->paginate($limit);

        return response()->json([
            'success' => true,
            'message' => 'Notes retrieved successfully',
            'data' => $notes->items(),
            'pagination' => [
                'current_page' => $notes->currentPage(),
                'last_page' => $notes->lastPage(),
                'per_page' => $notes->perPage(),
                'total' => $notes->total(),
            ],
        ]);
    }

    /**
     * POST /api/notes
     * Create a note. Embedding generation happens automatically via NoteObserver.
     */
    public function store(StoreNoteRequest $request): JsonResponse
    {
        $note = Note::create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Note created successfully',
            'data' => $note,
        ], 201);
    }

    /**
     * GET /api/notes/{note}
     */
    public function show(Note $note): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Note retrieved successfully',
            'data' => $note,
        ]);
    }

    /**
     * PUT/PATCH /api/notes/{note}
     */
    public function update(UpdateNoteRequest $request, Note $note): JsonResponse
    {
        $note->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Note updated successfully',
            'data' => $note->fresh(),
        ]);
    }

    /**
     * DELETE /api/notes/{note}
     */
    public function destroy(Note $note): JsonResponse
    {
        $note->delete();

        return response()->json([
            'success' => true,
            'message' => 'Note deleted successfully',
        ]);
    }

    /**
     * GET /api/notes/search?q=...&limit=...
     *
     * Semantic search: embeds the query with the same model used for notes,
     * then ranks notes by cosine similarity to the query vector. Notes that
     * don't yet have an embedding (e.g. created while OpenAI was down) are
     * skipped. Falls back to a plain LIKE search if OpenAI is unavailable,
     * so search keeps working in a degraded mode.
     */
    public function search(SearchNotesRequest $request, OpenAIService $openAI): JsonResponse
    {
        $query = $request->validated('q');
        $limit = (int) $request->validated('limit', 10);

        try {
            $queryEmbedding = $openAI->generateEmbedding($query);

            $results = Note::query()
                ->whereNotNull('embedding')
                ->get()
                ->map(function (Note $note) use ($queryEmbedding) {
                    $score = $note->cosineSimilarityWith($queryEmbedding);

                    return $score === null ? null : ['note' => $note, 'score' => $score];
                })
                ->filter()
                ->sortByDesc('score')
                ->take($limit)
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Semantic search results',
                'mode' => 'semantic',
                'data' => $results->map(fn ($r) => [
                    ...$r['note']->toArray(),
                    'similarity' => round($r['score'], 4),
                ]),
            ]);
        } catch (RuntimeException $e) {
            Log::warning('Falling back to keyword search', ['error' => $e->getMessage()]);

            $notes = Note::query()
                    ->whereRaw('LOWER(title) LIKE ?', ['%'.strtolower($query).'%'])
                    ->orWhereRaw('LOWER(content) LIKE ?', ['%'.strtolower($query).'%'])
                    ->latest()
                    ->limit($limit)
                    ->get();
            return response()->json([
                'success' => true,
                'message' => 'Keyword search results (AI search temporarily unavailable)',
                'mode' => 'keyword_fallback',
                'data' => $notes,
            ]);
        }
    }

    /**
     * POST /api/notes/{note}/summary
     * Generates (and caches) an AI summary of the note's content.
     */
    public function summary(Request $request, Note $note, SummarizerInterface $summarizer): JsonResponse
    {
        if ($note->summary && ! $request->boolean('regenerate')) {
            return response()->json([
                'success' => true,
                'message' => 'Summary retrieved (cached)',
                'data' => ['id' => $note->id, 'summary' => $note->summary],
            ]);
        }

        try {
            $summary = $summarizer->summarize(
                $note->content,
                (int) config('ai.summarizer.max_tokens', 256),
            );
            $note->forceFill(['summary' => $summary])->save();

            return response()->json([
                'success' => true,
                'message' => 'Summary generated successfully',
                'data' => ['id' => $note->id, 'summary' => $summary],
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate summary. Please try again shortly.',
            ], 503);
        }
    }
}
