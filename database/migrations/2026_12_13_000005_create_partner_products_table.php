<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('partner_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->onDelete('cascade');
            $table->foreignId('product_id')->constrained('products')->onDelete('cascade');
            $table->decimal('partner_price', 10, 2)->nullable(); // Actual price from partner
            $table->enum('availability', ['in_stock', 'out_of_stock', 'pre_order', 'custom_order'])->default('in_stock');
            $table->integer('production_estimate_hours')->nullable(); // Estimated production time
            $table->timestamp('last_confirmation_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            
            // Unique constraint: each partner can have each product only once
            $table->unique(['partner_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('partner_products');
    }
};