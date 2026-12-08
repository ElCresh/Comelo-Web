<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per delta file of Open Food Facts read completely; failures go to the logs.
        Schema::create('off_delta_imports', function (Blueprint $table) {
            $table->string('file', 100)->primary();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('imported_at');
            $table->integer('products_read');
            $table->integer('products_updated');
            $table->integer('products_found');
            $table->integer('households_queued');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('off_delta_imports');
    }
};
