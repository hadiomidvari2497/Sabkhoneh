<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('property_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('request_type', 12)->index();
            $table->string('property_type', 24)->index();
            $table->string('province', 100)->nullable();
            $table->string('city', 100)->index();
            $table->string('neighborhood', 120)->nullable()->index();
            $table->unsignedBigInteger('min_budget')->nullable();
            $table->unsignedBigInteger('max_budget')->nullable();
            $table->decimal('min_area', 10, 2)->nullable();
            $table->decimal('max_area', 10, 2)->nullable();
            $table->unsignedTinyInteger('bedrooms')->nullable();
            $table->text('description');
            $table->string('status', 16)->default('open')->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->index(['status', 'request_type', 'city']);
        });

        Schema::create('property_request_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_request_id')->constrained('property_requests')->cascadeOnDelete();
            $table->foreignId('property_listing_id')->constrained('property_listings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('message');
            $table->string('status', 16)->default('pending')->index();
            $table->timestamps();
            $table->unique(['property_request_id', 'property_listing_id'], 'pr_offers_request_listing_unique');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_request_offers');
        Schema::dropIfExists('property_requests');
    }
};
