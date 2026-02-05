<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue\Jobs;

use Illuminate\Bus\Batch;
use Illuminate\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class ProcessDocumentJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use Queueable;
    use InteractsWithQueue;
    use SerializesModels;

    private const CHUNK_SIZE = 1200;

    private const CHUNK_OVERLAP = 120;

    public string $connection = 'redis';

    public string $queue = 'documents';

    public int $tries = 3;

    public int $timeout = 120;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly int $documentId,
    ) {
    }

    public function uniqueId(): string
    {
        return (string) $this->documentId;
    }

    public function handle(
        DatabaseManager $database,
        Filesystem $filesystem,
        Dispatcher $bus,
    ): void {
        $core = $database->connection();

        $document = $core->table('documents')
            ->where('id', $this->documentId)
            ->first(['id', 'path', 'status']);

        if ($document === null) {
            return;
        }

        if ((string) $document->status === 'processing') {
            return;
        }

        $core->table('documents')
            ->where('id', $this->documentId)
            ->update([
                'status' => 'processing',
                'error' => null,
                'updated_at' => now(),
            ]);

        try {
            $text = $filesystem->get($this->resolveDocumentPath((string) $document->path, $filesystem));
            $chunks = $this->splitIntoChunks($text);
            $chunkIds = $this->persistChunks($core, $this->documentId, $chunks);

            $database->connection('vectors')
                ->table('embeddings')
                ->where('document_id', $this->documentId)
                ->delete();

            if ($chunkIds === []) {
                $this->markReady($core, $this->documentId);

                return;
            }

            $jobs = array_map(
                fn (int $chunkId): GenerateEmbeddingForChunkJob => new GenerateEmbeddingForChunkJob($this->documentId, $chunkId),
                $chunkIds
            );

            $documentId = $this->documentId;

            $bus->batch($jobs)
                ->name("document:{$documentId}:embeddings")
                ->allowFailures(false)
                ->onConnection('redis')
                ->onQueue('embeddings')
                ->then(static function (Batch $batch) use ($documentId): void {
                    DB::table('documents')
                        ->where('id', $documentId)
                        ->update([
                            'status' => 'ready',
                            'error' => null,
                            'updated_at' => now(),
                        ]);
                })
                ->catch(static function (Batch $batch, Throwable $exception) use ($documentId): void {
                    DB::table('documents')
                        ->where('id', $documentId)
                        ->update([
                            'status' => 'failed',
                            'error' => self::truncateError($exception),
                            'updated_at' => now(),
                        ]);
                })
                ->dispatch();
        } catch (Throwable $exception) {
            $core->table('documents')
                ->where('id', $this->documentId)
                ->update([
                    'status' => 'failed',
                    'error' => self::truncateError($exception),
                    'updated_at' => now(),
                ]);

            throw $exception;
        }
    }

    private function resolveDocumentPath(string $path, Filesystem $filesystem): string
    {
        $candidates = array_unique([
            $path,
            base_path($path),
            storage_path($path),
            storage_path('app/'.$path),
        ]);

        foreach ($candidates as $candidate) {
            if ($filesystem->isFile($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException(sprintf('Document file not found: "%s".', $path));
    }

    /**
     * @return list<string>
     */
    private function splitIntoChunks(string $text): array
    {
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($normalized === '') {
            return [];
        }

        $chunks = [];
        $length = strlen($normalized);
        $start = 0;

        while ($start < $length) {
            $maxEnd = min($start + self::CHUNK_SIZE, $length);
            $end = $maxEnd;

            if ($maxEnd < $length) {
                $slice = substr($normalized, $start, self::CHUNK_SIZE);
                $breakpoint = strrpos($slice, ' ');

                if (is_int($breakpoint) && $breakpoint > (int) (self::CHUNK_SIZE * 0.5)) {
                    $end = $start + $breakpoint;
                }
            }

            $chunk = trim(substr($normalized, $start, $end - $start));

            if ($chunk !== '') {
                $chunks[] = $chunk;
            }

            if ($end >= $length) {
                break;
            }

            $start = max($end - self::CHUNK_OVERLAP, $start + 1);
        }

        return $chunks;
    }

    /**
     * @param list<string> $chunks
     * @return list<int>
     */
    private function persistChunks(ConnectionInterface $core, int $documentId, array $chunks): array
    {
        $now = now();
        $rows = [];

        foreach ($chunks as $position => $content) {
            $rows[] = [
                'document_id' => $documentId,
                'position' => $position,
                'content' => $content,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $core->transaction(function () use ($core, $documentId, $rows, $chunks): void {
            if ($rows !== []) {
                $core->table('document_chunks')->upsert(
                    $rows,
                    ['document_id', 'position'],
                    ['content', 'updated_at']
                );
            }

            if ($chunks === []) {
                $core->table('document_chunks')
                    ->where('document_id', $documentId)
                    ->delete();

                return;
            }

            $core->table('document_chunks')
                ->where('document_id', $documentId)
                ->where('position', '>=', count($chunks))
                ->delete();
        });

        return $core->table('document_chunks')
            ->where('document_id', $documentId)
            ->orderBy('position')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    private function markReady(ConnectionInterface $core, int $documentId): void
    {
        $core->table('documents')
            ->where('id', $documentId)
            ->update([
                'status' => 'ready',
                'error' => null,
                'updated_at' => now(),
            ]);
    }

    private static function truncateError(Throwable $exception): string
    {
        return substr($exception->getMessage(), 0, 5000);
    }
}
