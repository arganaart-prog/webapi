<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_quotes', function (Blueprint $table) {
            $table->string('destination_name')->nullable()->after('service_area');
            $table->text('location_source_url')->nullable()->after('destination_name');
        });

        Schema::table('whatsapp_webhook_events', function (Blueprint $table) {
            $table->string('delivery_escalation_message_id')->nullable()->unique();
            $table->timestamp('delivery_escalation_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_webhook_events', function (Blueprint $table) {
            $table->dropUnique(['delivery_escalation_message_id']);
            $table->dropColumn(['delivery_escalation_message_id', 'delivery_escalation_sent_at']);
        });

        Schema::table('delivery_quotes', function (Blueprint $table) {
            $table->dropColumn(['destination_name', 'location_source_url']);
        });
    }
};
