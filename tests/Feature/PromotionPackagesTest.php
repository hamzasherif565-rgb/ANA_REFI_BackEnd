<?php

namespace Tests\Feature;

use App\Models\FeatureRequest;
use App\Models\Listing;
use App\Models\PromotionPreference;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PromotionPackagesTest extends TestCase
{
    private function createTables(): void
    {
        Schema::create('auth_users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('email');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('public_listings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('host_id');
            $table->string('type');
            $table->string('status');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category');
            $table->string('location')->nullable();
            $table->timestamps();
        });
        Schema::create('public_feature_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('listing_id');
            $table->uuid('host_id');
            $table->string('status');
            $table->string('payment_status');
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_22_000001_add_promotion_packages.php'))->up();
    }

    public function test_only_opted_in_matching_customers_receive_each_scheduled_promotion_once(): void
    {
        $this->createTables();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'promotions.ai_key' => 'test', 'mail.default' => 'smtp']);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-25 09:00:00', 'UTC'));
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'عرض المنتج']]]])]);
        Mail::fake();
        $host = User::create(['email' => 'host@example.test']);
        $customer = User::create(['email' => 'customer@example.test']);
        $other = User::create(['email' => 'other@example.test']);
        PromotionPreference::create(['user_id' => $customer->id, 'enabled' => true, 'categories' => ['Food']]);
        PromotionPreference::create(['user_id' => $other->id, 'enabled' => true, 'categories' => ['Art']]);
        $listing = Listing::create(['host_id' => $host->id, 'type' => 'product', 'status' => 'active',
            'title' => 'Dates', 'category' => 'Food']);
        $campaign = FeatureRequest::create(['host_id' => $host->id, 'listing_id' => $listing->id,
            'status' => 'approved', 'payment_status' => 'paid', 'package_code' => 'weekly', 'send_day' => 5,
            'next_send_at' => now('Africa/Cairo')->startOfDay()->utc(), 'ends_at' => now()->addWeek()]);
        $this->artisan('promotions:send')->assertSuccessful();
        $this->artisan('promotions:send')->assertSuccessful();
        $this->assertSame(1, DB::table('promotion_deliveries')->whereNotNull('sent_at')->count());
        $this->assertTrue($campaign->refresh()->next_send_at->isFuture());
        Http::assertSentCount(1);
    }

    public function test_preferences_require_consent_and_a_real_category(): void
    {
        $this->createTables();
        $user = User::create(['email' => 'customer@example.test']);
        Listing::create(['host_id' => $user->id, 'type' => 'product', 'status' => 'active',
            'title' => 'Dates', 'category' => 'Food']);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/promotion-preferences')
            ->assertOk()->assertJsonPath('data.enabled', false);
        $this->putJson('/api/v1/promotion-preferences', ['enabled' => true, 'categories' => ['Unknown']])
            ->assertUnprocessable();
        $this->putJson('/api/v1/promotion-preferences', ['enabled' => true, 'categories' => ['Food']])
            ->assertOk()->assertJsonPath('data.enabled', true);
    }
}
