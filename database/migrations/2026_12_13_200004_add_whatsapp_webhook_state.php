<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('bot_paused_until')->nullable()->after('is_active');
        });

        Schema::create('whatsapp_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('wamid')->unique();
            $table->string('event_type', 32);
            $table->json('payload');
            $table->string('status', 20)->default('queued')->index();
            $table->foreignId('response_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->foreignId('showcase_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->foreignId('stock_response_id')->nullable()->constrained('stock_responses')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
        });

        Schema::table('stock_responses', function (Blueprint $table) {
            $table->foreignId('whatsapp_webhook_event_id')
                ->nullable()
                ->unique()
                ->constrained('whatsapp_webhook_events')
                ->nullOnDelete();
        });

        Schema::table('stock_requests', function (Blueprint $table) {
            $table->foreignId('whatsapp_webhook_event_id')
                ->nullable()
                ->constrained('whatsapp_webhook_events')
                ->nullOnDelete();
            $table->index(
                ['whatsapp_webhook_event_id', 'partner_id', 'product_id'],
                'stock_requests_webhook_partner_product_index'
            );
            $table->unique(
                ['whatsapp_webhook_event_id', 'partner_id', 'product_id'],
                'stock_requests_webhook_partner_product_unique'
            );
        });
    }

    public function down(): void
    {
        if (DB::table('whatsapp_webhook_events')->exists()) {
            throw new \RuntimeException(
                'Cannot roll back WhatsApp webhook state while webhook events exist.'
            );
        }

        Schema::table('stock_requests', function (Blueprint $table) {
            $table->dropUnique('stock_requests_webhook_partner_product_unique');
            $table->dropIndex('stock_requests_webhook_partner_product_index');
            $table->dropConstrainedForeignId('whatsapp_webhook_event_id');
        });

        Schema::table('stock_responses', function (Blueprint $table) {
            $table->dropUnique('stock_responses_whatsapp_webhook_event_id_unique');
            $table->dropConstrainedForeignId('whatsapp_webhook_event_id');
        });

        Schema::dropIfExists('whatsapp_webhook_events');

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('bot_paused_until');
        });
    }
};
