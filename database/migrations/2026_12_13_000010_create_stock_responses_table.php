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
        Schema::create('stock_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_request_id')->constrained('stock_requests')->onDelete('cascade');
            $table->foreignId('partner_id')->constrained('partners')->onDelete('cascade');
            $table->enum('availability', ['available', 'not_available', 'pre_order', 'custom_order']);
            $table->decimal('confirmed_price', 10, 2)->nullable();
            $table->integer('production_estimate_hours')->nullable();
            $table->text('original_partner_response')->nullable(); // Raw response from partner
            $table->json('parsed_data')->nullable(); // Parsed structured data
            $table->timestamp('confirmation_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_responses');
    }
};