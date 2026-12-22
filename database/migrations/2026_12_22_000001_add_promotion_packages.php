<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('public_feature_requests', function (Blueprint $table) {
            $table->string('package_code', 32)->nullable();
            $table->unsignedTinyInteger('send_day')->nullable();
            $table->timestamp('next_send_at')->nullable();
            $table->timestamp('ends_at')->nullable();
        });
        Schema::create('promotion_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->unique();
            $table->json('categories');
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });
        Schema::create('promotion_deliveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('feature_request_id');
            $table->uuid('user_id');
            $table->timestamp('scheduled_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['feature_request_id', 'user_id', 'scheduled_at'], 'promotion_delivery_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_deliveries');
        Schema::dropIfExists('promotion_preferences');
        Schema::table('public_feature_requests', function (Blueprint $table) {
            $table->dropColumn(['package_code', 'send_day', 'next_send_at', 'ends_at']);
        });
    }
};
