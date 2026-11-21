<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('property_listings', function (Blueprint $table) {
            $table->timestamp('featured_until')->nullable()->index();
            $table->timestamp('bumped_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('property_listings', function (Blueprint $table) {
            $table->dropIndex(['featured_until']);
            $table->dropIndex(['bumped_at']);
            $table->dropColumn(['featured_until', 'bumped_at']);
        });
    }
};
