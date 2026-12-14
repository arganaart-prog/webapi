<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            $table->foreignId('partner_product_id')
                ->nullable()
                ->after('product_id')
                ->constrained('partner_products')
                ->nullOnDelete();
            $table->string('disk')->default('public');
            $table->boolean('is_current')->default(true);
            $table->index(['partner_product_id', 'image_type', 'is_current'], 'product_images_offer_type_current_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_images', 'partner_product_id')
            && \Illuminate\Support\Facades\DB::table('product_images')->whereNotNull('partner_product_id')->exists()) {
            throw new \RuntimeException(
                'Cannot remove partner image ownership while partner offer images exist.'
            );
        }

        Schema::table('product_images', function (Blueprint $table) {
            $table->dropForeign('product_images_partner_product_id_foreign');
        });

        Schema::table('product_images', function (Blueprint $table) {
            $table->dropIndex('product_images_offer_type_current_index');
        });

        Schema::table('product_images', function (Blueprint $table) {
            $table->dropColumn(['partner_product_id', 'disk', 'is_current']);
        });
    }
};
