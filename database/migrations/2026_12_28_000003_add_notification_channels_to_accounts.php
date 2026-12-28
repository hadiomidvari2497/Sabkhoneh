<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_channels')->nullable();
        });
        Schema::table('admin_users', function (Blueprint $table) {
            $table->json('notification_channels')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('admin_users', fn (Blueprint $table) => $table->dropColumn('notification_channels'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notification_channels'));
    }
};
