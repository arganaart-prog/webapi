<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->enum('status', [
                'active',
                'paused',
                'completed',
                'escalated',
                'waiting_for_partner',
                'waiting_partner',
                'waiting_admin',
            ])->default('active')->change();
        });

        Schema::table('whatsapp_webhook_events', function (Blueprint $table): void {
            $table->string('admin_escalation_message_id')->nullable();
            $table->timestamp('admin_escalation_sent_at')->nullable();
            $table->string('admin_escalation_image_message_id')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('conversations')
            ->whereIn('status', ['waiting_partner', 'waiting_admin'])
            ->update(['status' => 'active']);

        Schema::table('whatsapp_webhook_events', function (Blueprint $table): void {
            $table->dropColumn([
                'admin_escalation_message_id',
                'admin_escalation_sent_at',
                'admin_escalation_image_message_id',
            ]);
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->enum('status', [
                'active',
                'paused',
                'completed',
                'escalated',
                'waiting_for_partner',
            ])->default('active')->change();
        });
    }
};
