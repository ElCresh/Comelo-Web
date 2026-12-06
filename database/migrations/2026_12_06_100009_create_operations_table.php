<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 32);
            $table->json('data')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('received_at');
            $table->string('status', 8);
            $table->string('reason', 32)->nullable();
            $table->integer('applied_count')->nullable();

            $table->index(['household_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations');
    }
};
