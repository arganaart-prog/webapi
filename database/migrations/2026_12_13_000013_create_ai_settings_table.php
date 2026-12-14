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
        Schema::create('ai_settings', function (Blueprint $table) {
            $table->id();
            $table->string('personality_name');
            $table->text('system_instructions');
            $table->string('model_name')->default('gemini-2.0-flash');
            $table->float('temperature')->default(0.7);
            $table->integer('max_tokens')->default(1000);
            $table->integer('context_window')->default(10);
            $table->boolean('is_active')->default(true);
            $table->json('config_overrides')->nullable(); // Custom configuration overrides
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_settings');
    }
};