<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->string('barcode', 13)->nullable();
            $table->string('name', 150)->nullable();
            $table->string('brand', 100)->nullable();
            $table->string('package_description', 50)->nullable();
            $table->string('shape', 16)->nullable();
            $table->string('off_shape', 16)->nullable();
            $table->integer('typical_shelf_life_days')->nullable();
            $table->integer('opened_shelf_life_days')->nullable();
            $table->timestamp('off_completed_at')->nullable();
            $table->bigInteger('seq');
            $table->timestamps();

            $table->unique(['household_id', 'barcode']);
            $table->index(['household_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
