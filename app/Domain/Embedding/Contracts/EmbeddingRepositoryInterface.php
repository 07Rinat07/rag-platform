<?php

declare(strict_types=1);

namespace App\Domain\Embedding\Contracts;

use App\Domain\Embedding\ValueObjects\SimilarityResult;

interface EmbeddingRepositoryInterface
{
    /**
     * @param list<float> $vector
     */
    public function upsert(int $documentId, int $chunkId, int $dim, array $vector): void;

    /**
     * @param list<float> $queryVector
     * @return list<SimilarityResult>
     */
    public function searchTopK(?int $documentId, array $queryVector, int $k): array;
}
