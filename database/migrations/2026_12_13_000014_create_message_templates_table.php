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
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category'); // greeting, stock_inquiry, order_confirmation, etc.
            $table->string('language')->default('id');
            $table->text('content');
            $table->json('variables')->nullable(); // Available variables for template
            $table->boolean('is_approved')->default(false);
            $table->string('meta_template_id')->nullable(); // ID from Meta Business API
            $table->enum('meta_approval_status', ['pending', 'approved', 'rejected', 'deleted'])->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('message_templates');
    }
};