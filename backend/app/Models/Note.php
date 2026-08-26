<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Note extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'content',
    ];

    /**
     * The embedding is set internally (via NoteObserver) from AI-generated
     * vectors, never from user input, so it is intentionally excluded from
     * $fillable. It's also hidden from JSON output by default since it's a
     * large array of floats with no direct value to API consumers.
     */
    protected $hidden = [
        'embedding',
    ];

    protected function casts(): array
    {
        return [
            'embedding' => 'array',
        ];
    }

    /**
     * Cosine similarity between this note's stored embedding and a query vector.
     * Returns null if this note has no embedding yet.
     */
    public function cosineSimilarityWith(array $queryEmbedding): ?float
    {
        $vector = $this->embedding;

        if (empty($vector) || count($vector) !== count($queryEmbedding)) {
            return null;
        }

        $dotProduct = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        foreach ($vector as $i => $value) {
            $dotProduct += $value * $queryEmbedding[$i];
            $normA += $value ** 2;
            $normB += $queryEmbedding[$i] ** 2;
        }

        if ($normA === 0.0 || $normB === 0.0) {
            return null;
        }

        return $dotProduct / (sqrt($normA) * sqrt($normB));
    }
}
