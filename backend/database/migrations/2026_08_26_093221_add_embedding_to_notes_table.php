<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * We store the embedding as JSON (an array of floats) rather than a
     * database-specific vector column (e.g. pgvector's `vector` type).
     * This keeps the app portable across MySQL and PostgreSQL without
     * requiring a native vector extension to be installed, at the cost of
     * computing cosine similarity in PHP instead of in the database.
     * For larger datasets in production, swapping this for pgvector (with
     * an ivfflat/hnsw index) or a dedicated vector store (Pinecone,
     * Qdrant, Milvus) is the natural next step.
     */
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->json('embedding')->nullable()->after('content');
            $table->text('summary')->nullable()->after('embedding');
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->dropColumn(['embedding', 'summary']);
        });
    }
};
