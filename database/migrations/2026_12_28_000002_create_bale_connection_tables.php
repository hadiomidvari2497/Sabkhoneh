<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('bale_connections', function (Blueprint $table) {
            $table->id(); $table->morphs('connectable'); $table->string('chat_id', 32)->unique();
            $table->timestamp('connected_at'); $table->timestamps();
            $table->unique(['connectable_type', 'connectable_id']);
        });
        Schema::create('bale_link_tokens', function (Blueprint $table) {
            $table->id(); $table->morphs('connectable'); $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index(); $table->timestamp('used_at')->nullable(); $table->timestamps();
        });
        Schema::create('bale_webhook_updates', function (Blueprint $table) {
            $table->unsignedBigInteger('update_id')->primary(); $table->timestamp('received_at');
        });
    }
    public function down(): void {
        Schema::dropIfExists('bale_webhook_updates'); Schema::dropIfExists('bale_link_tokens'); Schema::dropIfExists('bale_connections');
    }
};
