# AI Notes — Notes Management System

A Laravel-based Notes API with AI-powered semantic search and AI-generated summaries,
plus a lightweight standalone frontend.

## Contents

- [Architecture](#architecture)
- [Tech stack](#tech-stack)
- [Setup](#setup)
- [Database schema](#database-schema)
- [API documentation](#api-documentation)
- [Semantic search design](#semantic-search-design)
- [Security](#security)
- [AI usage](#ai-usage)
- [Testing](#testing)
- [Docker](#docker)
- [Known limitations / next steps](#known-limitations--next-steps)

## Architecture

```
ai-notes-laravel/
├── backend/               Laravel 13 API application
│   ├── app/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/NoteController.php   CRUD + search + summary endpoints
│   │   │   └── Requests/                             Form Request validation classes
│   │   ├── Models/Note.php                           Eloquent model, cosine similarity helper
│   │   ├── Observers/NoteObserver.php                Auto-generates embeddings on save
│   │   ├── Services/OpenAIService.php                OpenAI embeddings for semantic search
│   │   └── Services/MistralSummarizer.php            Mistral summaries
│   ├── database/migrations/                          Schema (notes table, embedding/summary columns)
│   ├── routes/api.php                                API route definitions
│   └── tests/Feature/NoteApiTest.php                 Feature tests (OpenAI is mocked)
├── frontend/index.html    Single-file frontend (no build step) that talks to the API
├── docs/openapi.yaml      OpenAPI 3.0 spec (import into Swagger UI / Postman)
├── docker-compose.yml     App + Postgres + Redis
└── backend/Dockerfile
```

**Request flow for a note write:** `NoteController@store/update` → validates via a
`FormRequest` → `Note::create/update()` → `NoteObserver::saving()` fires, calls
`OpenAIService::generateEmbedding()`, and stores the resulting vector as JSON on the
row. Embedding generation failures are caught and logged; they never block the note
from being saved (the note is simply excluded from semantic search until it has an
embedding).

**Request flow for search:** `NoteController@search` embeds the query string with the
same model used for notes, loads all notes that have an embedding, ranks them by
cosine similarity (computed in PHP — see [Semantic search design](#semantic-search-design)),
and returns the top N. If OpenAI is unreachable, it degrades to a `LIKE` keyword search
on title/content rather than returning an error.

## Tech stack

- **Backend:** Laravel 13 (PHP 8.4)
- **Database:** PostgreSQL (MySQL also works — no Postgres-only features are used)
- **AI providers:** OpenAI (`text-embedding-3-small`) for embeddings and Mistral for summaries
- **Frontend:** Plain HTML/CSS/JS, no framework or build step
- **Testing:** Pest

## Setup

### Prerequisites

- PHP 8.4+, Composer
- PostgreSQL (or MySQL) running locally
- Node.js (only needed if you touch the unused Inertia/Vue scaffold — not required for the API or the plain frontend)
- An OpenAI API key for embeddings and a Mistral API key for summaries

### Steps

1. **Clone and install dependencies**
   ```bash
   cd backend
   composer install
   ```

2. **Configure environment**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Edit `.env`:
   ```
   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=ai_notes
   DB_USERNAME=ai_notes_user
   DB_PASSWORD=your_password

  OPENAI_API_KEY=sk-your-own-key
  MISTRAL_API_KEY=your-mistral-key
  AI_SUMMARIZER_PROVIDER=mistral
   ```
   > **Never commit a real API key.** `.env` is git-ignored; only `.env.example` (with
   > blank values) should be tracked.

3. **Create the database, then migrate**
   ```bash
   createdb ai_notes   # or the MySQL equivalent
   php artisan migrate
   ```

4. **Run the server**
   ```bash
   php artisan serve
   ```
   The API is now available at `http://localhost:8000/api`.

5. **Open the frontend**
   Just open `frontend/index.html` directly in a browser (double-click it, or
   `open frontend/index.html`). It talks to `http://localhost:8000/api` — no build
   step, no server needed for the frontend itself. If your API runs elsewhere, edit
   the `API_BASE` constant at the top of the `<script>` block.

6. **(Optional) Run tests**
   ```bash
   php artisan test
   ```
   All tests mock `OpenAIService`, so they run without a real API key or network access.

## Database schema

**`notes`**

| Column      | Type          | Notes                                              |
|-------------|---------------|-----------------------------------------------------|
| `id`        | bigint, PK    |                                                     |
| `title`     | string(255)   | required                                           |
| `content`   | text          | required                                           |
| `embedding` | json, nullable| vector of floats from `text-embedding-3-small`, hidden from API responses |
| `summary`   | text, nullable| cached AI summary, cleared automatically when content changes |
| `created_at`/`updated_at` | timestamps | |

`embedding` is stored as JSON rather than a database-native vector column — see
[Semantic search design](#semantic-search-design) for why.

## API documentation

Base URL: `http://localhost:8000/api`. Full machine-readable spec: [`docs/openapi.yaml`](docs/openapi.yaml)
(paste it into [editor.swagger.io](https://editor.swagger.io) or import into Postman).

All responses share a `{ success, message, data }` envelope.

| Method | Endpoint                     | Description                                   |
|--------|-------------------------------|------------------------------------------------|
| GET    | `/notes?page=1&limit=10`      | Paginated list of notes, newest first          |
| POST   | `/notes`                      | Create a note (`title`, `content`)             |
| GET    | `/notes/{id}`                 | Get a single note                              |
| PUT    | `/notes/{id}`                 | Update a note                                  |
| DELETE | `/notes/{id}`                 | Delete a note                                  |
| GET    | `/notes/search?q=...&limit=10`| AI semantic search over notes                  |
| POST   | `/notes/{id}/summary`         | Generate (or return cached) AI summary         |

**Example — create a note**
```bash
curl -X POST http://localhost:8000/api/notes \
  -H "Content-Type: application/json" \
  -d '{"title":"Grocery list","content":"Milk, eggs, spinach, coffee beans."}'
```

**Example — semantic search** (matches by meaning, not just shared words)
```bash
curl "http://localhost:8000/api/notes/search?q=things+to+buy+at+the+store"
```

**Example — summarize a note**
```bash
curl -X POST http://localhost:8000/api/notes/1/summary
```

HTTP status codes used: `200` (ok), `201` (created), `404` (not found), `422`
(validation error), `429` (rate limited), `503` (AI provider unavailable).

## Semantic search design

The assignment allows "embeddings/vector search or similar techniques." This project:

1. Generates an embedding for every note's `title + content` (via `NoteObserver`,
   triggered automatically on create/update) and stores it as JSON.
2. On search, embeds the query string the same way, then computes **cosine
   similarity** in PHP between the query vector and every note's stored vector
   (`Note::cosineSimilarityWith()`), and returns the top matches sorted by score.

This deliberately avoids a database-specific vector extension (e.g. Postgres'
`pgvector`) so the project runs on stock MySQL or PostgreSQL without extra setup.
The trade-off is that similarity is computed in application code rather than
indexed in the database, which is fine at note-taking-app scale (hundreds to a
few thousand notes) but wouldn't scale to millions of rows. For that, the natural
upgrade path is `pgvector` with an HNSW/IVFFlat index, or a dedicated vector
store (Pinecone, Qdrant, Milvus) — the `NoteObserver`/`OpenAIService` boundary
already isolates exactly the part that would need to change.

If the OpenAI call fails (key missing, network issue, rate limit), search falls
back to a plain `LIKE` keyword match on `title`/`content` rather than erroring out,
and the response includes `"mode": "keyword_fallback"` so the frontend can be
upfront about the degraded result.

## Security

- **SQL injection:** all queries go through Eloquent's query builder with bound
  parameters; there is no raw/interpolated SQL anywhere in the app.
- **Validation:** every write endpoint validates input via a dedicated `FormRequest`
  class (`StoreNoteRequest`, `UpdateNoteRequest`, `SearchNotesRequest`) with explicit
  length limits, returning `422` with field-level errors on failure.
- **Rate limiting:** the AI-backed endpoints (`/notes/search`, `/notes/{id}/summary`)
  are limited to 10 requests/minute per IP via a dedicated `ai` rate limiter, since
  each call costs OpenAI credits and is more expensive than a plain CRUD call.
  Standard CRUD endpoints use Laravel's default `api` throttle.
- **Secrets:** the OpenAI key lives only in `.env` (git-ignored), read via
  `config('services.openai.api_key')` — never hardcoded or logged. `OpenAIService`
  throws immediately at construction if the key is missing.
- **Mass assignment:** `Note::$fillable` only allows `title`/`content`; `embedding`
  and `summary` can only be set by server-side code (`NoteObserver`, the summary
  endpoint), never from request input.
- **CORS:** scoped to `api/*` routes only (see `vendor/laravel/framework` default,
  or publish `config/cors.php` to restrict `allowed_origins` to a specific domain
  in production instead of `*`).

## AI usage

This project itself was built with AI assistance. In the interest of transparency
for evaluators:

- **AI tool used:** Claude (Anthropic), used both to help scaffold/complete the
  Laravel backend and to generate the standalone frontend UI end-to-end.
- **Where AI was used:**
  - Writing `NoteController`, `NoteObserver`, `OpenAIService`, Form Request classes,
    migrations, and Feature tests.
  - Designing the semantic search approach (embedding + cosine similarity, with
    keyword fallback).
  - Generating the entire `frontend/index.html` (structure, styling, and JS logic).
  - Drafting this README and the OpenAPI spec.
- **How generated code was validated:**
  - Every endpoint was reasoned through manually against the assignment spec
    (status codes, response shape, pagination behavior).
  - Feature tests (`tests/Feature/NoteApiTest.php`) cover CRUD, validation errors,
    404s, summary generation, and search — with both AI services mocked so tests are
    deterministic and don't require network access or real API keys.
  - Before relying on this project, run `php artisan test` and manually exercise
    each endpoint (see the `curl` examples above) with a real database and real,
    rotated, non-committed provider keys.
- **What to double check yourself:** Provider model names and pricing can change;
  verify the configured embedding and Mistral models before relying on this in
  production, and load-test the in-PHP cosine similarity search
  against your expected note volume.

## Testing

```bash
cd backend
php artisan test
```

Covers: pagination, note creation + validation errors, show/404, update, delete,
summary generation (cached vs. freshly generated), and semantic search. Both AI
services are mocked in every test via `$this->mock()`, so no real API calls are made.

## Docker

```bash
export APP_KEY=$(php artisan key:generate --show)   # or hardcode a base64 key
export OPENAI_API_KEY=sk-your-own-key
export MISTRAL_API_KEY=your-mistral-key
docker compose up --build
```

Brings up the app (port 8000), Postgres (port 5432), and Redis (port 6379). Migrations
run automatically on container start.

## Known limitations / next steps

- Cosine similarity search runs in PHP over all notes with an embedding — fine at
  small-to-medium scale, not indexed for millions of rows (see [Semantic search design](#semantic-search-design)).
- No authentication/authorization layer — the assignment didn't call for user
  accounts, so all notes are effectively public/shared. Laravel Sanctum is already
  installed as a dependency if per-user notes are needed later.
- The frontend is intentionally framework-free for zero-setup grading; the repo
  also ships an (unused) Inertia + Vue starter kit under `backend/resources/js` from
  the original Laravel scaffold, which could be wired up instead if a SPA is preferred.
