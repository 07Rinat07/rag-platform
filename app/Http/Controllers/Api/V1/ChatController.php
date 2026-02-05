<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Application\Services\RagAnswerService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ChatController extends Controller
{
    public function query(Request $request, RagAnswerService $ragAnswerService): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:8000'],
            'document_id' => ['nullable', 'integer', 'min:1'],
            'top_k' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $answer = $ragAnswerService->answer(
            $validated['question'],
            $validated['document_id'] ?? null,
            $validated['top_k'] ?? null,
        );

        return response()->json([
            'data' => [
                'answer' => $answer,
            ],
        ]);
    }
}
