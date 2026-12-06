<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 8)->default('en');
            $table->string('timezone', 64)->default('UTC');
            $table->smallInteger('showcase_threshold_days')->default(7);
            $table->boolean('notifications_enabled')->default(true);
            $table->string('notification_time', 5)->default('08:00');
            $table->string('notification_scope', 16)->default('due_soon');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'locale', 'timezone', 'showcase_threshold_days',
                'notifications_enabled', 'notification_time', 'notification_scope',
            ]);
        });
    }
};
