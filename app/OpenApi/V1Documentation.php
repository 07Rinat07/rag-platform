<?php

declare(strict_types=1);

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'RAG Platform API',
    description: 'API для загрузки документов, обработки чанков и RAG-запросов.',
)]
#[OA\Server(
    url: 'http://localhost',
    description: 'Базовый URL API',
)]
#[OA\Tag(
    name: 'Documents',
    description: 'Операции с документами',
)]
#[OA\Tag(
    name: 'Chat',
    description: 'RAG-запросы',
)]
final class V1Documentation
{
    #[OA\Post(
        path: '/api/v1/documents',
        tags: ['Documents'],
        summary: 'Загрузить документ и поставить в очередь обработки',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['file'],
                    properties: [
                        new OA\Property(property: 'file', type: 'string', format: 'binary'),
                        new OA\Property(property: 'title', type: 'string', maxLength: 255, nullable: true),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(
                response: 202,
                description: 'Документ принят в обработку',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'id', type: 'integer', example: 1),
                                new OA\Property(property: 'status', type: 'string', example: 'queued'),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(
                response: 422,
                description: 'Ошибка валидации',
            ),
        ],
    )]
    public function uploadDocument(): void
    {
    }

    #[OA\Get(
        path: '/api/v1/documents/{id}/status',
        tags: ['Documents'],
        summary: 'Получить статус обработки документа',
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer', minimum: 1),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Статус документа',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'id', type: 'integer', example: 1),
                                new OA\Property(property: 'title', type: 'string', example: 'Architecture Notes'),
                                new OA\Property(property: 'status', type: 'string', example: 'ready'),
                                new OA\Property(property: 'error', type: 'string', nullable: true),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(
                response: 404,
                description: 'Документ не найден',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Document not found.'),
                    ],
                    type: 'object',
                ),
            ),
        ],
    )]
    public function getDocumentStatus(): void
    {
    }

    #[OA\Post(
        path: '/api/v1/chat/query',
        tags: ['Chat'],
        summary: 'Выполнить RAG-запрос',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['question'],
                properties: [
                    new OA\Property(property: 'question', type: 'string', maxLength: 8000, example: 'Что такое RAG?'),
                    new OA\Property(property: 'document_id', type: 'integer', nullable: true, example: 1),
                    new OA\Property(property: 'top_k', type: 'integer', nullable: true, minimum: 1, maximum: 50, example: 5),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Ответ модели',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(
                                    property: 'answer',
                                    type: 'string',
                                    example: 'RAG объединяет retrieval и generation.',
                                ),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(
                response: 422,
                description: 'Ошибка валидации',
            ),
        ],
    )]
    public function queryChat(): void
    {
    }
}
