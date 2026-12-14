<?php

namespace App\Providers;

use App\Services\Catalog\ImageService;
use App\Services\Catalog\ProductSearchService;
use Illuminate\Support\ServiceProvider;

class CatalogServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(ProductSearchService::class, function ($app) {
            return new ProductSearchService();
        });

        $this->app->singleton(ImageService::class, function ($app) {
            return new ImageService();
        });

        $this->app->singleton('product-search', function ($app) {
            return $app->make(ProductSearchService::class);
        });

        $this->app->singleton('image-service', function ($app) {
            return $app->make(ImageService::class);
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Publish configuration if needed
        // $this->publishes([
        //     __DIR__.'/../config/catalog.php' => config_path('catalog.php'),
        // ], 'catalog-config');
    }
}