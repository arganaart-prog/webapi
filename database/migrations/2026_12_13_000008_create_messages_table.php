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
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->onDelete('cascade');
            $table->enum('sender_type', ['customer', 'ai', 'admin', 'partner']); // Using enum from MessageSenderType
            $table->text('content')->nullable(); // For text messages
            $table->enum('message_type', ['text', 'image', 'document', 'audio', 'video', 'template'])->default('text');
            $table->string('whatsapp_message_id')->nullable()->unique(); // WhatsApp message ID
            $table->string('media_url')->nullable(); // For media messages
            $table->enum('delivery_status', ['sent', 'delivered', 'read', 'failed'])->default('sent');
            $table->json('metadata')->nullable(); // Additional message metadata
            $table->timestamps();
            
            // Index for faster queries
            $table->index(['conversation_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};