<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Domain\Embedding\Contracts\EmbeddingRepositoryInterface;
use App\Domain\Embedding\ValueObjects\SimilarityResult;
use App\Domain\Shared\Contracts\AIClientInterface;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsDocumentSchema;
use Tests\Fakes\FakeAIClient;
use Tests\Fakes\FakeEmbeddingRepository;
use Tests\TestCase;

final class ChatControllerTest extends TestCase
{
    use BuildsDocumentSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rebuildDocumentSchema();
        config()->set('cache.stores.redis', ['driver' => 'array', 'serialize' => false]);
    }

    public function test_query_returns_rag_answer_with_contextual_chunks(): void
    {
        $documentId = (int) DB::table('documents')->insertGetId([
            'title' => 'RAG Basics',
            'path' => 'documents/rag.txt',
            'status' => 'ready',
            'error' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $chunkIdA = (int) DB::table('document_chunks')->insertGetId([
            'document_id' => $documentId,
            'position' => 0,
            'content' => 'RAG combines retrieval with generation.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $chunkIdB = (int) DB::table('document_chunks')->insertGetId([
            'document_id' => $documentId,
            'position' => 1,
            'content' => 'Embeddings are used to find similar chunks.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $aiClient = new FakeAIClient();
        $aiClient->setEmbeddingForInput('What is RAG?', [0.9, 0.1, 0.0]);
        $aiClient->queueChatResponse('RAG uses retrieval to ground generation.');

        $repository = new FakeEmbeddingRepository();
        $repository->setSearchResults($documentId, [
            new SimilarityResult($chunkIdA, 0.97),
            new SimilarityResult($chunkIdB, 0.88),
        ]);

        $this->app->instance(AIClientInterface::class, $aiClient);
        $this->app->instance(EmbeddingRepositoryInterface::class, $repository);

        $response = $this->postJson('/api/v1/chat/query', [
            'question' => 'What is RAG?',
            'document_id' => $documentId,
            'top_k' => 2,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.answer', 'RAG uses retrieval to ground generation.');

        $this->assertSame(1, $aiClient->embedCalls);
        $this->assertSame(1, $aiClient->chatCalls);
        $this->assertCount(1, $repository->searchCalls);
        $this->assertSame($documentId, $repository->searchCalls[0]['document_id']);
        $this->assertSame(2, $repository->searchCalls[0]['k']);

        $userPrompt = (string) ($aiClient->chatInputs[0][1]['content'] ?? '');
        $this->assertStringContainsString('Chunk #'.$chunkIdA, $userPrompt);
        $this->assertStringContainsString('Chunk #'.$chunkIdB, $userPrompt);
        $this->assertStringContainsString('What is RAG?', $userPrompt);
    }
}
