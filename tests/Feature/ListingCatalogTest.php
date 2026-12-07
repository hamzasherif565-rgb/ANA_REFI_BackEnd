<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ListingCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('public_listings', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('host_id');
            $table->string('type');
            $table->string('status')->default('active');
            $table->string('title');
            $table->json('images')->nullable();
            $table->string('ai_verification_status')->default('not_submitted');
            $table->timestamps();
        });
        Schema::create('auth_users', function (Blueprint $table): void {
            $table->string('id')->primary();
        });
        Schema::create('public_profiles', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('display_name')->nullable();
            $table->string('avatar_url')->nullable();
        });
        Schema::create('public_reviews', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('listing_id');
            $table->unsignedTinyInteger('rating');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('public_reviews');
        Schema::dropIfExists('public_profiles');
        Schema::dropIfExists('auth_users');
        Schema::dropIfExists('public_listings');
        parent::tearDown();
    }

    public function test_public_product_catalog_honors_filters_and_returns_storage_urls(): void
    {
        $productId = (string) Str::uuid();
        DB::table('public_listings')->insert([
            'id' => $productId,
            'host_id' => 'host-1',
            'type' => 'product',
            'status' => 'active',
            'title' => 'Olive oil',
            'images' => json_encode(['listings/host-1/olive.jpg']),
            'ai_verification_status' => 'not_submitted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/listings?type=product')
            ->assertOk()
            ->assertJsonPath('data.0.id', $productId)
            ->assertJsonPath(
                'data.0.image_urls.0',
                config('filesystems.disks.public.url').'/listings/host-1/olive.jpg',
            );
        $this->getJson('/api/v1/listings?type=product&status=draft')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_legacy_host_folder_image_paths_resolve_to_the_current_upload_folder(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('listings/host-1/legacy.jpg', 'test-image');

        $listingId = (string) Str::uuid();
        DB::table('public_listings')->insert([
            'id' => $listingId,
            'host_id' => 'host-1',
            'type' => 'product',
            'status' => 'active',
            'title' => 'Legacy image',
            'images' => json_encode(['host-1/legacy.jpg']),
            'ai_verification_status' => 'not_submitted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/listings?type=product&search=Legacy%20image')
            ->assertOk()
            ->assertJsonPath(
                'data.0.image_urls.0',
                config('filesystems.disks.public.url').'/listings/host-1/legacy.jpg',
            );
    }
}
