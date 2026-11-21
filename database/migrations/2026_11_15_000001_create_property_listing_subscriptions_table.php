<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_listing_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('plan_key', 80);
            $table->string('plan_name', 120);
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('starts_at');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
            $table->index(['user_id', 'status', 'expires_at'], 'pls_user_status_expiry_idx');
        });

        Schema::create('property_listing_subscription_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('plan_key', 80);
            $table->string('plan_name', 120);
            $table->unsignedSmallInteger('duration_days');
            $table->unsignedBigInteger('amount');
            $table->string('gateway', 40);
            $table->string('gateway_id', 100)->nullable();
            $table->string('authority', 150)->nullable()->index();
            $table->string('id_get', 150)->nullable()->index();
            $table->string('ref_id', 150)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('paid_at')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_listing_subscription_orders');
        Schema::dropIfExists('property_listing_subscriptions');
    }
};
