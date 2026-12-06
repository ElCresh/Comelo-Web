<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('places', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('type', 8);
            $table->integer('position')->default(0);
            $table->bigInteger('seq');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['household_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('places');
    }
};
