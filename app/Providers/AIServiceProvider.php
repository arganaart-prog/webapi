<?php

namespace App\Providers;

use App\Services\AI\AIServiceInterface;
use App\Services\AI\GeminiService;
use Illuminate\Support\ServiceProvider;

class AIServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(AIServiceInterface::class, function ($app) {
            return $app->make(GeminiService::class);
        });

        $this->app->singleton('ai-service', function ($app) {
            return $app->make(AIServiceInterface::class);
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Publish configuration if needed
        // $this->publishes([
        //     __DIR__.'/../config/ai.php' => config_path('ai.php'),
        // ], 'ai-config');
    }
}