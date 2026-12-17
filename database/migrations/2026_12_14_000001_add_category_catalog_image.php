<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->string('catalog_image_path')->nullable()->after('description');
            $table->string('catalog_image_disk', 20)->nullable()->after('catalog_image_path');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropColumn(['catalog_image_path', 'catalog_image_disk']);
        });
    }
};
