<?php

namespace App\Providers;

use App\Domain\Embedding\Contracts\EmbeddingRepositoryInterface;
use App\Domain\Shared\Contracts\AIClientInterface;
use App\Infrastructure\AI\OpenAIClient;
use App\Infrastructure\Persistence\PgVectorEmbeddingRepository;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AIClientInterface::class, OpenAIClient::class);
        $this->app->bind(EmbeddingRepositoryInterface::class, PgVectorEmbeddingRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
