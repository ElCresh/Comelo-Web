<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_aliases', function (Blueprint $table) {
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->uuid('old_product_id');
            $table->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
            $table->bigInteger('seq');
            $table->timestamp('created_at')->nullable();

            $table->primary(['household_id', 'old_product_id']);
            $table->index(['household_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_aliases');
    }
};
