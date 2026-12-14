<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_webhook_event_id')
                ->constrained('whatsapp_webhook_events')
                ->cascadeOnDelete();
            $table->foreignId('partner_product_id')
                ->constrained('partner_products')
                ->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('service_area', 150);
            $table->string('status', 30)->default('requested');
            $table->decimal('quoted_fee', 10, 2)->nullable();
            $table->text('partner_response')->nullable();
            $table->string('partner_request_message_id')->nullable()->unique();
            $table->foreignId('partner_response_event_id')
                ->nullable()
                ->unique()
                ->constrained('whatsapp_webhook_events')
                ->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['whatsapp_webhook_event_id', 'partner_product_id'],
                'delivery_quotes_event_offer_unique'
            );
            $table->index(['partner_product_id', 'status']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('delivery_quotes') && DB::table('delivery_quotes')->exists()) {
            throw new \RuntimeException('Cannot roll back delivery quotes while quote records exist.');
        }

        Schema::dropIfExists('delivery_quotes');
    }
};
