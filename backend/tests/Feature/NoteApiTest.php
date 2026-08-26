<?php

use App\Models\Note;
use App\Services\OpenAIService;
use App\Services\SummarizerInterface;

/**
 * External AI services are mocked throughout so these tests never hit the
 * network, run predictably in CI, and don't burn API credits.
 */
function fakeEmbedding(int $dims = 1536): array
{
    return array_fill(0, $dims, 0.01);
}

beforeEach(function () {
    $this->mock(OpenAIService::class, function ($mock) {
        $mock->shouldReceive('generateEmbedding')->andReturn(fakeEmbedding());
    });

    $this->mock(SummarizerInterface::class, function ($mock) {
        $mock->shouldReceive('summarize')->andReturn('A concise AI-generated summary.');
    });
});

test('it lists paginated notes', function () {
    Note::factory()->count(15)->create();

    $response = $this->getJson('/api/notes?limit=10');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('pagination.total', 15)
        ->assertJsonPath('pagination.per_page', 10);
});

test('it creates a note with validation', function () {
    $response = $this->postJson('/api/notes', [
        'title' => 'My first note',
        'content' => 'Some content about Laravel and AI.',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.title', 'My first note');

    $this->assertDatabaseHas('notes', ['title' => 'My first note']);
});

test('it rejects invalid note creation', function () {
    $response = $this->postJson('/api/notes', ['title' => '']);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['title', 'content']);
});

test('it shows a single note', function () {
    $note = Note::factory()->create();

    $response = $this->getJson("/api/notes/{$note->id}");

    $response->assertOk()->assertJsonPath('data.id', $note->id);
});

test('it returns 404 for a missing note', function () {
    $response = $this->getJson('/api/notes/999999');

    $response->assertStatus(404);
});

test('it updates a note', function () {
    $note = Note::factory()->create(['title' => 'Old title']);

    $response = $this->putJson("/api/notes/{$note->id}", ['title' => 'New title']);

    $response->assertOk()->assertJsonPath('data.title', 'New title');
    $this->assertDatabaseHas('notes', ['id' => $note->id, 'title' => 'New title']);
});

test('it deletes a note', function () {
    $note = Note::factory()->create();

    $response = $this->deleteJson("/api/notes/{$note->id}");

    $response->assertOk()->assertJsonPath('success', true);
    $this->assertDatabaseMissing('notes', ['id' => $note->id]);
});

test('it generates and caches an AI summary', function () {
    $note = Note::factory()->create();

    $response = $this->postJson("/api/notes/{$note->id}/summary");

    $response->assertOk()
        ->assertJsonPath('data.summary', 'A concise AI-generated summary.');

    $this->assertDatabaseHas('notes', [
        'id' => $note->id,
        'summary' => 'A concise AI-generated summary.',
    ]);
});

test('it performs semantic search', function () {
    Note::factory()->create(['title' => 'Laravel tips', 'content' => 'Eloquent and Artisan tricks.']);
    Note::factory()->create(['title' => 'Cooking recipes', 'content' => 'How to make pasta.']);

    $response = $this->getJson('/api/notes/search?q=Laravel+framework');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('mode', 'semantic');
});
