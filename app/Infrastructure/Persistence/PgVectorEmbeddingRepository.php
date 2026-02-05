<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Embedding\Contracts\EmbeddingRepositoryInterface;
use App\Domain\Embedding\ValueObjects\SimilarityResult;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

final class PgVectorEmbeddingRepository implements EmbeddingRepositoryInterface
{
    public function __construct(
        private readonly DatabaseManager $database,
    ) {
    }

    /**
     * @param list<float> $vector
     */
    public function upsert(int $documentId, int $chunkId, int $dim, array $vector): void
    {
        if ($documentId < 1) {
            throw new InvalidArgumentException('documentId must be a positive integer.');
        }

        if ($chunkId < 1) {
            throw new InvalidArgumentException('chunkId must be a positive integer.');
        }

        if ($dim < 1) {
            throw new InvalidArgumentException('dim must be a positive integer.');
        }

        if (count($vector) !== $dim) {
            throw new InvalidArgumentException('dim must match vector length.');
        }

        $this->connection()->statement(
            '
            INSERT INTO embeddings (document_id, chunk_id, dim, embedding, created_at, updated_at)
            VALUES (?, ?, ?, ?::vector, NOW(), NOW())
            ON CONFLICT (chunk_id)
            DO UPDATE SET
                document_id = EXCLUDED.document_id,
                dim = EXCLUDED.dim,
                embedding = EXCLUDED.embedding,
                updated_at = NOW()
            ',
            [$documentId, $chunkId, $dim, $this->toVectorLiteral($vector)]
        );
    }

    /**
     * @param list<float> $queryVector
     * @return list<SimilarityResult>
     */
    public function searchTopK(?int $documentId, array $queryVector, int $k): array
    {
        if ($k < 1) {
            return [];
        }

        if ($documentId !== null && $documentId < 1) {
            throw new InvalidArgumentException('documentId must be null or a positive integer.');
        }

        $vectorLiteral = $this->toVectorLiteral($queryVector);

        $sql = '
            SELECT
                chunk_id,
                1 - (embedding <=> ?::vector) AS score
            FROM embeddings
        ';

        $bindings = [$vectorLiteral];

        if ($documentId !== null) {
            $sql .= ' WHERE document_id = ?';
            $bindings[] = $documentId;
        }

        $sql .= ' ORDER BY embedding <=> ?::vector ASC LIMIT ?';
        $bindings[] = $vectorLiteral;
        $bindings[] = $k;

        $rows = $this->connection()->select($sql, $bindings);

        $results = [];

        foreach ($rows as $row) {
            $results[] = new SimilarityResult(
                (int) $row->chunk_id,
                (float) $row->score,
            );
        }

        return $results;
    }

    private function connection(): ConnectionInterface
    {
        return $this->database->connection('vectors');
    }

    /**
     * @param list<float> $vector
     */
    private function toVectorLiteral(array $vector): string
    {
        if ($vector === []) {
            throw new InvalidArgumentException('Vector must not be empty.');
        }

        $values = [];

        foreach ($vector as $value) {
            if (!is_numeric($value)) {
                throw new InvalidArgumentException('Vector must contain only numeric values.');
            }

            $number = (float) $value;

            if (is_nan($number) || is_infinite($number)) {
                throw new InvalidArgumentException('Vector values must be finite numbers.');
            }

            $formatted = rtrim(rtrim(sprintf('%.15F', $number), '0'), '.');
            $values[] = $formatted === '' ? '0' : $formatted;
        }

        return '['.implode(',', $values).']';
    }
}
