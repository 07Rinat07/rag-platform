<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Infrastructure\Queue\Jobs\ProcessDocumentJob;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\BuildsDocumentSchema;
use Tests\TestCase;

final class DocumentControllerTest extends TestCase
{
    use BuildsDocumentSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rebuildDocumentSchema();
    }

    public function test_upload_enqueues_document_processing_job(): void
    {
        Storage::fake('local');
        Queue::fake();

        $response = $this->postJson('/api/v1/documents', [
            'title' => 'Architecture Notes',
            'file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ]);

        $response
            ->assertStatus(Response::HTTP_ACCEPTED)
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonStructure(['data' => ['id', 'status']]);

        $documentId = (int) $response->json('data.id');
        $this->assertGreaterThan(0, $documentId);

        $document = DB::table('documents')->where('id', $documentId)->first();
        $this->assertNotNull($document);
        $this->assertSame('Architecture Notes', $document->title);
        $this->assertSame('queued', $document->status);
        Storage::disk('local')->assertExists((string) $document->path);

        Queue::assertPushed(ProcessDocumentJob::class, function (ProcessDocumentJob $job) use ($documentId): bool {
            return $job->documentId === $documentId;
        });
    }

    public function test_status_endpoint_returns_document_status_payload(): void
    {
        $documentId = (int) DB::table('documents')->insertGetId([
            'title' => 'Doc 1',
            'path' => 'documents/doc-1.txt',
            'status' => 'processing',
            'error' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson("/api/v1/documents/{$documentId}/status");

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $documentId)
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.error', null);
    }
}
