<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait BuildsDocumentSchema
{
    protected function rebuildDocumentSchema(): void
    {
        Schema::dropIfExists('document_chunks');
        Schema::dropIfExists('documents');

        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('path');
            $table->string('status')->index();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('document_chunks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->longText('content');
            $table->timestamps();

            $table->unique(['document_id', 'position']);
        });
    }
}
