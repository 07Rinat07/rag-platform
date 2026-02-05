<?php

namespace App\Providers;

use App\Domain\Shared\Contracts\AIClientInterface;
use App\Infrastructure\AI\OpenAIClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AIClientInterface::class, OpenAIClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
