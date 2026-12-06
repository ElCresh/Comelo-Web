<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained('products');
            $table->foreignUuid('place_id')->constrained('places');
            $table->integer('count');
            $table->date('expiry_date')->nullable();
            $table->boolean('expiry_month_only')->default(false);
            $table->date('opened_on')->nullable();
            $table->integer('opened_shelf_life_days')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('updated_at')->nullable();
            $table->bigInteger('seq');

            $table->index(['household_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
