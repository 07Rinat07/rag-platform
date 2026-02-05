<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Services;

use App\Application\Services\RagAnswerService;
use App\Domain\Embedding\ValueObjects\SimilarityResult;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsDocumentSchema;
use Tests\Fakes\FakeAIClient;
use Tests\Fakes\FakeEmbeddingRepository;
use Tests\TestCase;

final class RagAnswerServiceTest extends TestCase
{
    use BuildsDocumentSchema;

    private FakeAIClient $aiClient;

    private FakeEmbeddingRepository $repository;

    private RagAnswerService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rebuildDocumentSchema();
        config()->set('cache.stores.redis', ['driver' => 'array', 'serialize' => false]);
        config()->set('ai.rag.top_k', 3);
        config()->set('ai.rag.cache_ttl_seconds', 60);
        config()->set('ai.rag.max_context_chars', 5000);
        config()->set('ai.rag.system_prompt', 'Use context only.');

        $this->aiClient = new FakeAIClient();
        $this->repository = new FakeEmbeddingRepository();
        $this->service = new RagAnswerService(
            $this->aiClient,
            $this->repository,
            $this->app->make(DatabaseManager::class),
            $this->app->make(CacheFactory::class),
            $this->app->make(ConfigRepository::class),
        );
    }

    public function test_answer_builds_context_from_top_k_chunks(): void
    {
        $documentId = (int) DB::table('documents')->insertGetId([
            'title' => 'Intro',
            'path' => 'documents/intro.txt',
            'status' => 'ready',
            'error' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $chunkIdOne = (int) DB::table('document_chunks')->insertGetId([
            'document_id' => $documentId,
            'position' => 0,
            'content' => 'Chunk one explains retrieval.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $chunkIdTwo = (int) DB::table('document_chunks')->insertGetId([
            'document_id' => $documentId,
            'position' => 1,
            'content' => 'Chunk two explains generation.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->aiClient->setEmbeddingForInput('Explain RAG', [1.0, 0.0, 0.0]);
        $this->aiClient->queueChatResponse('RAG is retrieval + generation.');
        $this->repository->setSearchResults($documentId, [
            new SimilarityResult($chunkIdTwo, 0.95),
            new SimilarityResult($chunkIdOne, 0.80),
        ]);

        $answer = $this->service->answer('Explain RAG', $documentId, 2);

        $this->assertSame('RAG is retrieval + generation.', $answer);
        $this->assertCount(1, $this->repository->searchCalls);
        $this->assertSame($documentId, $this->repository->searchCalls[0]['document_id']);
        $this->assertSame(2, $this->repository->searchCalls[0]['k']);
        $this->assertSame([1.0, 0.0, 0.0], $this->repository->searchCalls[0]['query_vector']);

        $userPrompt = (string) ($this->aiClient->chatInputs[0][1]['content'] ?? '');
        $this->assertStringContainsString('Chunk #'.$chunkIdTwo, $userPrompt);
        $this->assertStringContainsString('Chunk #'.$chunkIdOne, $userPrompt);
        $this->assertStringContainsString('Chunk two explains generation.', $userPrompt);
        $this->assertStringContainsString('Chunk one explains retrieval.', $userPrompt);
    }

    public function test_answer_uses_cache_for_repeated_questions(): void
    {
        $documentId = (int) DB::table('documents')->insertGetId([
            'title' => 'Cache Doc',
            'path' => 'documents/cache.txt',
            'status' => 'ready',
            'error' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $chunkId = (int) DB::table('document_chunks')->insertGetId([
            'document_id' => $documentId,
            'position' => 0,
            'content' => 'Caching avoids repeated expensive operations.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->aiClient->setEmbeddingForInput('Why cache?', [0.2, 0.3, 0.5]);
        $this->aiClient->queueChatResponse('Caching avoids recomputation.');
        $this->aiClient->setDefaultChatResponse('This should not be used.');

        $this->repository->setSearchResults($documentId, [
            new SimilarityResult($chunkId, 0.99),
        ]);

        $first = $this->service->answer('Why cache?', $documentId, 1);
        $second = $this->service->answer('Why cache?', $documentId, 1);

        $this->assertSame('Caching avoids recomputation.', $first);
        $this->assertSame($first, $second);
        $this->assertSame(1, $this->aiClient->embedCalls);
        $this->assertSame(1, $this->aiClient->chatCalls);
        $this->assertCount(1, $this->repository->searchCalls);
    }
}
