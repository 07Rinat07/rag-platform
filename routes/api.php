<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\DocumentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/documents', [DocumentController::class, 'store']);
    Route::get('/documents/{id}/status', [DocumentController::class, 'status'])->whereNumber('id');

    Route::post('/chat/query', [ChatController::class, 'query']);
});
