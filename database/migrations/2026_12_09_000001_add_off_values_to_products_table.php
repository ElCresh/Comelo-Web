<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The values the product received from Open Food Facts; server only. The index serves
        // the lookups by code across households of the daily updates.
        Schema::table('products', function (Blueprint $table) {
            $table->json('off_values')->nullable();
            $table->index('barcode');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['barcode']);
            $table->dropColumn('off_values');
        });
    }
};
