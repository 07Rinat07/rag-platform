<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run this migration only on the PostgreSQL vectors connection.
     *
     * @var string
     */
    protected $connection = 'vectors';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $dimension = (int) config('database.connections.vectors.vector_dimension');

        if ($dimension < 1) {
            throw new RuntimeException('Invalid vector dimension. Set VECTORS_DB_VECTOR_DIMENSION to a positive integer.');
        }

        $connection = DB::connection($this->connection);

        $connection->statement("
            CREATE TABLE embeddings (
                id BIGSERIAL PRIMARY KEY,
                document_id BIGINT NOT NULL,
                chunk_id BIGINT NOT NULL UNIQUE,
                dim SMALLINT NOT NULL,
                embedding VECTOR({$dimension}) NOT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NULL,
                updated_at TIMESTAMP(0) WITHOUT TIME ZONE NULL
            )
        ");

        $connection->statement('CREATE INDEX embeddings_document_id_idx ON embeddings (document_id)');
        $connection->statement('CREATE INDEX embeddings_embedding_hnsw_cosine_idx ON embeddings USING hnsw (embedding vector_cosine_ops)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::connection($this->connection)->statement('DROP TABLE IF EXISTS embeddings');
    }
};
