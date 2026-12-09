<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('off_contributions', function (Blueprint $table) {
            $table->json('sent_values')->nullable();
            $table->timestamp('write_attempted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('error', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('off_contributions', function (Blueprint $table) {
            $table->dropColumn(['sent_values', 'write_attempted_at', 'sent_at', 'error']);
        });
    }
};
