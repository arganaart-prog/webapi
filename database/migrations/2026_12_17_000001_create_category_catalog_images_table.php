<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_catalog_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('image_path');
            $table->string('disk', 20)->default('public');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['category_id', 'sort_order']);
        });

        if (Schema::hasColumn('categories', 'catalog_image_path')
            && Schema::hasColumn('categories', 'catalog_image_disk')) {
            DB::table('categories')
                ->whereNotNull('catalog_image_path')
                ->orderBy('id')
                ->get(['id', 'catalog_image_path', 'catalog_image_disk', 'created_at', 'updated_at'])
                ->each(function (object $category): void {
                    DB::table('category_catalog_images')->insert([
                        'category_id' => $category->id,
                        'image_path' => $category->catalog_image_path,
                        'disk' => $category->catalog_image_disk ?: 'public',
                        'sort_order' => 0,
                        'created_at' => $category->created_at,
                        'updated_at' => $category->updated_at,
                    ]);
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('category_catalog_images');
    }
};
