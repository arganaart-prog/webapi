<?php

use App\Http\Controllers\AI\AITestController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\PartnerProductController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\PublicCatalogController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\ProductManagementController;
use App\Http\Controllers\Admin\PartnerManagementController;
use App\Http\Controllers\Admin\PartnerOfferManagementController;
use App\Http\Controllers\Admin\CategoryManagementController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/admin/login', [AdminAuthController::class, 'create'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('admin.login.store');

Route::post('/admin/logout', [AdminAuthController::class, 'destroy'])
    ->middleware('catalog.admin')
    ->name('admin.logout');

Route::middleware('catalog.admin')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::resource('products', ProductManagementController::class)->except(['destroy']);
    Route::post('/products/{product}/archive', [ProductManagementController::class, 'archive'])
        ->name('products.archive');
    Route::resource('partners', PartnerManagementController::class)->except(['show', 'destroy']);
    Route::resource('categories', CategoryManagementController::class)->except(['show', 'destroy']);
    Route::post('/categories/{category}/deactivate', [CategoryManagementController::class, 'deactivate'])
        ->name('categories.deactivate');
    Route::resource('offers', PartnerOfferManagementController::class)->except(['show', 'destroy']);
    Route::post('/offers/{offer}/archive', [PartnerOfferManagementController::class, 'archive'])
        ->name('offers.archive');
    Route::get('/offers/{offer}/reference-image', [PartnerOfferManagementController::class, 'referenceImage'])
        ->name('offers.reference-image');
    Route::delete('/offers/{offer}/images/{imageId}', [PartnerOfferManagementController::class, 'deleteImage'])
        ->whereNumber('imageId')
        ->name('offers.images.destroy');
});

// AI Testing Routes
Route::prefix('api/ai-test')->group(function () {
    Route::get('/intent', [AITestController::class, 'testIntentClassification']);
    Route::post('/intent', [AITestController::class, 'testIntentClassification']);
    
    Route::get('/response', [AITestController::class, 'testResponseGeneration']);
    Route::post('/response', [AITestController::class, 'testResponseGeneration']);
    
    Route::get('/catalog', [AITestController::class, 'testCatalogResponse']);
    Route::post('/catalog', [AITestController::class, 'testCatalogResponse']);
    
    Route::get('/partner-response', [AITestController::class, 'testPartnerResponseParsing']);
    Route::post('/partner-response', [AITestController::class, 'testPartnerResponseParsing']);
    
    Route::get('/settings', [AITestController::class, 'getAISettings']);
    
    Route::get('/workflow', [AITestController::class, 'testCompleteWorkflow']);
});

// Public Catalog API (No Authentication Required)
Route::prefix('api/catalog')->group(function () {
    // Categories
    Route::get('/categories', [PublicCatalogController::class, 'categories']);
    Route::get('/categories/{categoryIdentifier}/products', [PublicCatalogController::class, 'productsByCategory']);
    
    // Products
    Route::get('/products', [PublicCatalogController::class, 'products']);
    Route::get('/products/featured', [PublicCatalogController::class, 'featuredProducts']);
    Route::get('/products/recommendations', [PublicCatalogController::class, 'recommendations']);
    Route::get('/products/{productIdentifier}', [PublicCatalogController::class, 'showProduct']);
    
    // Search
    Route::get('/search', [PublicCatalogController::class, 'search']);
    Route::get('/search/suggestions', [PublicCatalogController::class, 'suggestions']);
    
    // Utilities
    Route::get('/statistics', [PublicCatalogController::class, 'statistics']);
    Route::get('/availability', [PublicCatalogController::class, 'availabilityByArea']);
    Route::get('/validate-code', [PublicCatalogController::class, 'validateProductCode']);
});

// Protected Catalog Management API (Authentication Required)
Route::middleware(['auth:sanctum', 'catalog.admin'])->prefix('api/admin/catalog')->group(function () {
    // Categories Management
    Route::apiResource('categories', CategoryController::class);
    Route::post('/categories/bulk-status', [CategoryController::class, 'bulkUpdateStatus']);
    Route::post('/categories/reorder', [CategoryController::class, 'reorder']);
    Route::get('/categories/{category}/products', [CategoryController::class, 'products']);
    Route::get('/categories/statistics', [CategoryController::class, 'statistics']);
    
    // Products Management
    Route::apiResource('products', ProductController::class);
    Route::post('/products/{product}/images', [ProductController::class, 'uploadImages']);
    Route::get('/products/{product}/images', [ProductController::class, 'getImages']);
    Route::delete('/products/{product}/images/{imageId}', [ProductController::class, 'deleteImage']);
    Route::put('/products/{product}/images/{imageId}/primary', [ProductController::class, 'setPrimaryImage']);
    Route::put('/products/{product}/images/order', [ProductController::class, 'updateImageOrder']);
    
    Route::post('/products/bulk-status', [ProductController::class, 'bulkUpdateStatus']);
    Route::post('/products/bulk-featured', [ProductController::class, 'bulkUpdateFeatured']);
    Route::get('/products/statistics', [ProductController::class, 'statistics']);
    Route::get('/products/search/suggestions', [ProductController::class, 'searchSuggestions']);
    Route::get('/products/availability', [ProductController::class, 'productsWithAvailability']);
    Route::get('/products/validate/code', [ProductController::class, 'validateCode']);
    Route::get('/products/generate/next-code', [ProductController::class, 'generateNextCode']);
    
    // Partner Products Management
    Route::get('/products/{product}/partners', [PartnerProductController::class, 'index']);
    Route::get('/partners/{partner}/products', [PartnerProductController::class, 'forPartner']);
    Route::post('/partner-products', [PartnerProductController::class, 'store']);
    Route::post('/partner-products/bulk', [PartnerProductController::class, 'bulkAssociate']);
    Route::apiResource('partner-products', PartnerProductController::class)->except(['store', 'index']);
    Route::put('/partner-products/{partnerProduct}/confirm', [PartnerProductController::class, 'updateConfirmation']);
    Route::get('/partner-products/statistics', [PartnerProductController::class, 'statistics']);
    Route::get('/products/{product}/available-partners', [PartnerProductController::class, 'availablePartners']);
    Route::get('/partners/{partner}/available-products', [PartnerProductController::class, 'availableProducts']);
});
