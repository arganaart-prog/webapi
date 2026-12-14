<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('keywords')->nullable();
            $table->string('status')->default('active')->change();
        });

    }

    public function down(): void
    {
        $hasCatalogSpecificData = DB::table('products')
            ->whereNotNull('keywords')
            ->orWhereIn('status', ['draft', 'archived'])
            ->exists();

        if ($hasCatalogSpecificData) {
            throw new \RuntimeException(
                'Cannot roll back catalog product fields while draft/archive status or keywords data exists.'
            );
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('keywords');
            $table->enum('status', ['active', 'inactive', 'discontinued'])
                ->default('active')
                ->change();
        });
    }
};
