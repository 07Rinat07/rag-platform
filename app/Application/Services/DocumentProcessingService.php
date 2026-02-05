<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Infrastructure\Queue\Jobs\ProcessDocumentJob;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\UploadedFile;
use RuntimeException;

final class DocumentProcessingService
{
    public function __construct(
        private readonly DatabaseManager $database,
        private readonly FilesystemFactory $filesystem,
        private readonly Dispatcher $bus,
    ) {
    }

    /**
     * @return array{id:int,status:string,title:string,path:string}
     */
    public function uploadAndEnqueue(UploadedFile $file, ?string $title = null): array
    {
        $storedPath = $this->filesystem->disk('local')->putFile('documents', $file);

        if (!is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('Failed to store uploaded document.');
        }

        $resolvedTitle = trim((string) $title);

        if ($resolvedTitle === '') {
            $resolvedTitle = $file->getClientOriginalName() ?: basename($storedPath);
        }

        $now = now();

        $documentId = (int) $this->database->connection()
            ->table('documents')
            ->insertGetId([
                'title' => $resolvedTitle,
                'path' => $storedPath,
                'status' => 'queued',
                'error' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        $this->bus->dispatch(new ProcessDocumentJob($documentId));

        return [
            'id' => $documentId,
            'status' => 'queued',
            'title' => $resolvedTitle,
            'path' => $storedPath,
        ];
    }

    /**
     * @return array{id:int,title:string,status:string,error:?string}|null
     */
    public function findStatus(int $documentId): ?array
    {
        $row = $this->database->connection()
            ->table('documents')
            ->where('id', $documentId)
            ->first(['id', 'title', 'status', 'error']);

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row->id,
            'title' => (string) $row->title,
            'status' => (string) $row->status,
            'error' => $row->error !== null ? (string) $row->error : null,
        ];
    }
}
