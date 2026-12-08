<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pieces in one package of a multipack; null means not decided (behaves like 1).
        // SQLite applies a CHECK only when it is part of the column definition.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE products ADD COLUMN units_per_package SMALLINT NULL CHECK (units_per_package BETWEEN 1 AND 99)');
        } else {
            Schema::table('products', function (Blueprint $table) {
                $table->smallInteger('units_per_package')->nullable();
            });

            DB::statement('ALTER TABLE products ADD CONSTRAINT products_units_per_package_check CHECK (units_per_package BETWEEN 1 AND 99)');
        }

        Schema::table('items', function (Blueprint $table) {
            // Whether count is a number of pieces rather than of packages.
            $table->boolean('counts_pieces')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('counts_pieces');
        });

        if (DB::getDriverName() !== 'sqlite') {
            // DROP CONSTRAINT works for check constraints on PostgreSQL, MySQL 8.0.19+ and MariaDB;
            // DROP CHECK is MySQL-only.
            DB::statement('ALTER TABLE products DROP CONSTRAINT products_units_per_package_check');
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('units_per_package');
        });
    }
};
