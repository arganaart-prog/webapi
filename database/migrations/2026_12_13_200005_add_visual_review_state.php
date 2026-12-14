<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_webhook_events', function (Blueprint $table) {
            $table->json('visual_match_data')->nullable();
            $table->foreignId('matched_partner_product_id')
                ->nullable()
                ->constrained('partner_products')
                ->nullOnDelete();
            $table->foreignId('review_message_id')
                ->nullable()
                ->constrained('messages')
                ->nullOnDelete();
            $table->timestamp('visual_review_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('whatsapp_webhook_events')
            ->whereNotNull('visual_match_data')
            ->orWhereNotNull('review_message_id')
            ->exists()) {
            throw new \RuntimeException(
                'Cannot roll back visual review state while visual results or review messages exist.'
            );
        }

        Schema::table('whatsapp_webhook_events', function (Blueprint $table) {
            $table->dropForeign('whatsapp_webhook_events_matched_partner_product_id_foreign');
            $table->dropForeign('whatsapp_webhook_events_review_message_id_foreign');
            $table->dropColumn([
                'visual_match_data',
                'matched_partner_product_id',
                'review_message_id',
                'visual_review_sent_at',
            ]);
        });
    }
};
