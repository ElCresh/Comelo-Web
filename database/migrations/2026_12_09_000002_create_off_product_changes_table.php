<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per field of a cached product that changed on Open Food Facts. No foreign key:
        // the history stays when the cached row is emptied.
        Schema::create('off_product_changes', function (Blueprint $table) {
            $table->id();
            $table->string('barcode', 13)->index();
            $table->string('field', 32);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->string('source', 16);
            $table->timestamp('off_modified_at')->nullable();
            $table->timestamp('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('off_product_changes');
    }
};
