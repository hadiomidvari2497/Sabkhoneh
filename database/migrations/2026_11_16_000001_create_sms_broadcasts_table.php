<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('message');
            $table->json('recipients');
            $table->unsignedInteger('recipient_count')->default(0);
            $table->dateTime('scheduled_at')->index();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('queued_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->dateTime('processed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_broadcasts');
    }
};
