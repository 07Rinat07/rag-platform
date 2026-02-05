<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue\Jobs;

use App\Domain\Embedding\Contracts\EmbeddingRepositoryInterface;
use App\Domain\Shared\Contracts\AIClientInterface;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use InvalidArgumentException;

final class GenerateEmbeddingForChunkJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public string $connection = 'redis';

    public string $queue = 'embeddings';

    public int $tries = 5;

    public int $timeout = 120;

    public function __construct(
        public readonly int $documentId,
        public readonly int $chunkId,
    ) {
        if ($documentId < 1) {
            throw new InvalidArgumentException('documentId must be a positive integer.');
        }

        if ($chunkId < 1) {
            throw new InvalidArgumentException('chunkId must be a positive integer.');
        }
    }

    public function handle(
        DatabaseManager $database,
        AIClientInterface $aiClient,
        EmbeddingRepositoryInterface $embeddingRepository,
    ): void {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $chunk = $database->connection()
            ->table('document_chunks')
            ->where('id', $this->chunkId)
            ->where('document_id', $this->documentId)
            ->first(['id', 'document_id', 'content']);

        if ($chunk === null) {
            $database->connection('vectors')
                ->table('embeddings')
                ->where('chunk_id', $this->chunkId)
                ->delete();

            return;
        }

        $vector = $aiClient->embed((string) $chunk->content);

        $embeddingRepository->upsert(
            (int) $chunk->document_id,
            (int) $chunk->id,
            count($vector),
            $vector,
        );
    }
}
