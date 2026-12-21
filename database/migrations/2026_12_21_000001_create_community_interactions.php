<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('public_community_posts', function (Blueprint $table) {
            $table->json('images')->nullable();
        });
        Schema::create('community_likes', function (Blueprint $table) {
            $table->char('post_id', 36);
            $table->char('user_id', 36);
            $table->primary(['post_id', 'user_id']);
            $table->foreign('post_id')->references('id')->on('public_community_posts')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('auth_users')->cascadeOnDelete();
        });
        Schema::create('community_comments', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->char('post_id', 36);
            $table->char('user_id', 36);
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('post_id')->references('id')->on('public_community_posts')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('auth_users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_comments');
        Schema::dropIfExists('community_likes');
        Schema::table('public_community_posts', function (Blueprint $table) {
            $table->dropColumn('images');
        });
    }
};
