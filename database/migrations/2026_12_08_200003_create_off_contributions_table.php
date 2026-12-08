<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The administrators' decision on a barcode that Open Food Facts does not know.
        Schema::create('off_contributions', function (Blueprint $table) {
            $table->string('barcode', 13)->primary();
            $table->string('status', 16);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('off_contributions');
    }
};
