<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_products', function (Blueprint $table) {
            $table->index('partner_id', 'partner_products_partner_id_index');
        });

        Schema::table('partner_products', function (Blueprint $table) {
            $table->dropUnique('partner_products_partner_id_product_id_unique');
            $table->string('code')->nullable()->unique();
            $table->string('design_name')->nullable();
            $table->decimal('floragate_price', 10, 2)->nullable();
            $table->json('service_areas')->nullable();
            $table->boolean('service_area_unavailable')->default(false);
            $table->text('production_notes')->nullable();
            $table->string('status')->default('draft')->index();
        });

        foreach (DB::table('partner_products')->orderBy('id')->get(['id', 'product_id', 'partner_id']) as $offer) {
            $productName = DB::table('products')->where('id', $offer->product_id)->value('name');

            DB::table('partner_products')->where('id', $offer->id)->update([
                'code' => sprintf('FG-P%03d-M%03d-O%03d', $offer->product_id, $offer->partner_id, $offer->id),
                'design_name' => $productName ?: 'Desain existing',
            ]);
        }

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('partner_product_id')
                ->nullable()
                ->after('product_id')
                ->constrained('partner_products')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        $hasOfferHistory = DB::table('partner_products')
            ->whereNotNull('code')
            ->orWhereNotNull('design_name')
            ->orWhereNotNull('floragate_price')
            ->orWhereNotNull('service_areas')
            ->orWhereNotNull('production_notes')
            ->exists();
        $hasOfferOrderLinks = DB::table('order_items')
            ->whereNotNull('partner_product_id')
            ->exists();

        if ($hasOfferHistory || $hasOfferOrderLinks) {
            throw new \RuntimeException(
                'Cannot roll back partner offer management while offer metadata or order links exist.'
            );
        }

        $hasDuplicatePairs = DB::table('partner_products')
            ->select('partner_id', 'product_id')
            ->groupBy('partner_id', 'product_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicatePairs) {
            throw new \RuntimeException(
                'Cannot restore one-offer-per-product/partner constraint while duplicate offers exist.'
            );
        }

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_product_id');
        });

        Schema::table('partner_products', function (Blueprint $table) {
            $table->dropUnique('partner_products_code_unique');
            $table->dropIndex('partner_products_status_index');
            $table->dropColumn([
                'code',
                'design_name',
                'floragate_price',
                'service_areas',
                'service_area_unavailable',
                'production_notes',
                'status',
            ]);
            $table->unique(['partner_id', 'product_id']);
        });

        Schema::table('partner_products', function (Blueprint $table) {
            $table->dropIndex('partner_products_partner_id_index');
        });
    }
};
