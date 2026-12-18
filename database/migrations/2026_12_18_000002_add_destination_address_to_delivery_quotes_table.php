<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_quotes', function (Blueprint $table): void {
            $table->text('destination_address')->nullable()->after('destination_name');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_quotes', function (Blueprint $table): void {
            $table->dropColumn('destination_address');
        });
    }
};
