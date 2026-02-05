<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Domain\Embedding\Contracts\EmbeddingRepositoryInterface;
use App\Domain\Embedding\ValueObjects\SimilarityResult;
use App\Domain\Shared\Contracts\AIClientInterface;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;
use Throwable;

final class RagAnswerService
{
    private CacheRepository $cache;

    private int $defaultTopK;

    private int $cacheTtlSeconds;

    private int $maxContextChars;

    private string $systemPrompt;

    public function __construct(
        private readonly AIClientInterface $aiClient,
        private readonly EmbeddingRepositoryInterface $embeddingRepository,
        private readonly DatabaseManager $database,
        CacheFactory $cacheFactory,
        ConfigRepository $config,
    ) {
        $this->cache = $cacheFactory->store('redis');
        $this->defaultTopK = max(1, (int) $config->get('ai.rag.top_k', 5));
        $this->cacheTtlSeconds = max(1, (int) $config->get('ai.rag.cache_ttl_seconds', 120));
        $this->maxContextChars = max(1, (int) $config->get('ai.rag.max_context_chars', 12000));
        $this->systemPrompt = (string) $config->get(
            'ai.rag.system_prompt',
            'You are a helpful assistant. Answer using the provided context. If context is insufficient, say so clearly.'
        );
    }

    public function answer(string $question, ?int $documentId = null, ?int $topK = null): string
    {
        $question = trim($question);

        if ($question === '') {
            throw new InvalidArgumentException('Question must not be empty.');
        }

        if ($documentId !== null && $documentId < 1) {
            throw new InvalidArgumentException('documentId must be null or a positive integer.');
        }

        $k = $topK ?? $this->defaultTopK;

        if ($k < 1) {
            throw new InvalidArgumentException('topK must be a positive integer.');
        }

        $cacheKey = $this->cacheKey($question, $documentId, $k);
        $cached = $this->getCached($cacheKey);

        if ($cached !== null) {
            return $cached;
        }

        $queryVector = $this->aiClient->embed($question);
        $similarChunks = $this->embeddingRepository->searchTopK($documentId, $queryVector, $k);
        $contentByChunkId = $this->loadChunkContents($similarChunks, $documentId);
        $context = $this->buildContext($similarChunks, $contentByChunkId);

        $answer = $this->aiClient->chat([
            ['role' => 'system', 'content' => $this->systemPrompt],
            [
                'role' => 'user',
                'content' => $this->buildUserPrompt($question, $context),
            ],
        ]);

        $this->putCached($cacheKey, $answer);

        return $answer;
    }

    /**
     * @param list<SimilarityResult> $results
     * @return array<int, string>
     */
    private function loadChunkContents(array $results, ?int $documentId): array
    {
        $chunkIds = [];

        foreach ($results as $result) {
            $chunkIds[] = $result->chunkId();
        }

        if ($chunkIds === []) {
            return [];
        }

        $query = $this->database->connection()
            ->table('document_chunks')
            ->whereIn('id', $chunkIds);

        if ($documentId !== null) {
            $query->where('document_id', $documentId);
        }

        $rows = $query->get(['id', 'content']);

        $contents = [];

        foreach ($rows as $row) {
            $contents[(int) $row->id] = (string) $row->content;
        }

        return $contents;
    }

    /**
     * @param list<SimilarityResult> $results
     * @param array<int, string> $contentByChunkId
     */
    private function buildContext(array $results, array $contentByChunkId): string
    {
        $sections = [];
        $contextLength = 0;

        foreach ($results as $result) {
            $chunkId = $result->chunkId();

            if (!isset($contentByChunkId[$chunkId])) {
                continue;
            }

            $section = sprintf(
                "Chunk #%d (score: %.4f)\n%s",
                $chunkId,
                $result->score(),
                $contentByChunkId[$chunkId]
            );

            $remaining = $this->maxContextChars - $contextLength;

            if ($remaining <= 0) {
                break;
            }

            if (strlen($section) > $remaining) {
                $section = substr($section, 0, $remaining);
            }

            if ($section === '') {
                break;
            }

            $sections[] = $section;
            $contextLength += strlen($section) + 2;
        }

        return implode("\n\n", $sections);
    }

    private function buildUserPrompt(string $question, string $context): string
    {
        if ($context === '') {
            return "Question:\n{$question}\n\nContext:\n(no relevant context found)";
        }

        return "Question:\n{$question}\n\nContext:\n{$context}";
    }

    private function cacheKey(string $question, ?int $documentId, int $topK): string
    {
        return 'rag:answer:'.hash('sha256', implode('|', [
            'v1',
            (string) ($documentId ?? 'all'),
            (string) $topK,
            $question,
        ]));
    }

    private function getCached(string $key): ?string
    {
        try {
            $value = $this->cache->get($key);
        } catch (Throwable) {
            return null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function putCached(string $key, string $answer): void
    {
        try {
            $this->cache->put($key, $answer, $this->cacheTtlSeconds);
        } catch (Throwable) {
            // Cache failures should not fail answer generation.
        }
    }
}
