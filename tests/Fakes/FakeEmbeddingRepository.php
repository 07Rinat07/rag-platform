<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Domain\Embedding\Contracts\EmbeddingRepositoryInterface;
use App\Domain\Embedding\ValueObjects\SimilarityResult;

final class FakeEmbeddingRepository implements EmbeddingRepositoryInterface
{
    /**
     * @var list<array{document_id:int,chunk_id:int,dim:int,vector:list<float>}>
     */
    public array $upsertCalls = [];

    /**
     * @var list<array{document_id:?int,query_vector:list<float>,k:int}>
     */
    public array $searchCalls = [];

    /**
     * @var array<string, list<SimilarityResult>>
     */
    private array $searchResultsByScope = [];

    /**
     * @param list<SimilarityResult> $results
     */
    public function setSearchResults(?int $documentId, array $results): void
    {
        $this->searchResultsByScope[$this->scopeKey($documentId)] = $results;
    }

    /**
     * @param list<float> $vector
     */
    public function upsert(int $documentId, int $chunkId, int $dim, array $vector): void
    {
        $this->upsertCalls[] = [
            'document_id' => $documentId,
            'chunk_id' => $chunkId,
            'dim' => $dim,
            'vector' => $vector,
        ];
    }

    /**
     * @param list<float> $queryVector
     * @return list<SimilarityResult>
     */
    public function searchTopK(?int $documentId, array $queryVector, int $k): array
    {
        $this->searchCalls[] = [
            'document_id' => $documentId,
            'query_vector' => $queryVector,
            'k' => $k,
        ];

        $results = $this->searchResultsByScope[$this->scopeKey($documentId)]
            ?? $this->searchResultsByScope[$this->scopeKey(null)]
            ?? [];

        return array_slice($results, 0, $k);
    }

    private function scopeKey(?int $documentId): string
    {
        return $documentId === null ? 'all' : (string) $documentId;
    }
}
