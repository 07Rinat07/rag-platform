<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Application\Services\DocumentProcessingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class DocumentController extends Controller
{
    public function store(Request $request, DocumentProcessingService $documentService): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file'],
            'title' => ['nullable', 'string', 'max:255'],
        ]);

        $document = $documentService->uploadAndEnqueue(
            $validated['file'],
            $validated['title'] ?? null,
        );

        return response()->json([
            'data' => [
                'id' => $document['id'],
                'status' => $document['status'],
            ],
        ], Response::HTTP_ACCEPTED);
    }

    public function status(int $id, DocumentProcessingService $documentService): JsonResponse
    {
        if ($id < 1) {
            return response()->json([
                'message' => 'Invalid document id.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $document = $documentService->findStatus($id);

        if ($document === null) {
            return response()->json([
                'message' => 'Document not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'data' => $document,
        ]);
    }
}
