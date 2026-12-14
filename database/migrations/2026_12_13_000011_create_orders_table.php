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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');
            $table->string('order_number')->unique();
            $table->enum('status', ['draft', 'pending', 'confirmed', 'processing', 'ready_for_delivery', 'delivered', 'cancelled'])->default('draft');
            $table->foreignId('partner_id')->nullable()->constrained('partners')->onDelete('set null');
            $table->decimal('total_price', 12, 2)->default(0);
            $table->enum('payment_status', ['pending', 'partial', 'paid', 'failed'])->default('pending');
            $table->json('delivery_info')->nullable(); // Delivery address, recipient, etc.
            $table->date('delivery_date')->nullable();
            $table->time('delivery_time')->nullable();
            $table->text('special_instructions')->nullable();
            $table->text('flower_board_text')->nullable(); // Text for flower boards
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index(['status', 'delivery_date']);
            $table->index(['customer_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};