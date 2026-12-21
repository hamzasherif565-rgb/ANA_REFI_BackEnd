<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommunityFeedTest extends TestCase
{
    public function test_members_can_publish_like_and_comment(): void
    {
        Schema::create('auth_users', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->timestamps();
        });
        Schema::create('public_profiles', function (Blueprint $table) {
            $table->char('id', 36)->primary();
        });
        Schema::create('public_community_posts', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->char('listing_id', 36)->nullable();
            $table->text('title')->nullable();
            $table->text('body');
            $table->text('image_url')->nullable();
            $table->timestamp('created_at');
        });
        (require database_path('migrations/2026_12_21_000001_create_community_interactions.php'))->up();
        $user = new User();
        $user->forceFill(['id' => (string) Str::uuid()])->save();
        $this->actingAs($user, 'sanctum');
        $id = $this->postJson('/api/v1/community/posts', [
            'title' => 'A visit', 'body' => 'An enjoyable visit.',
            'images' => ['https://example.test/visit.jpg', 'https://example.test/place.jpg'],
        ])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/community/posts/{$id}/like")->assertOk();
        $this->postJson("/api/v1/community/posts/{$id}/comments", ['body' => 'Thanks for sharing'])->assertCreated();
        $this->getJson('/api/v1/community/posts')->assertOk()
            ->assertJsonPath('data.data.0.likes_count', 1)
            ->assertJsonPath('data.data.0.comments_count', 1)
            ->assertJsonPath('data.data.0.images.1', 'https://example.test/place.jpg')
            ->assertJsonPath('data.data.0.liked_by_me', true);
        $this->getJson("/api/v1/community/posts/{$id}/comments")->assertOk()
            ->assertJsonPath('data.data.0.body', 'Thanks for sharing');
        $this->deleteJson("/api/v1/community/posts/{$id}/like")->assertOk();
    }
}
