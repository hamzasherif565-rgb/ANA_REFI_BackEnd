<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Services\PropertyAiVerificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PropertyAiReviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.property_ai.callback_secret' => 'test-callback-secret']);

        Schema::create('public_listings', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('host_id');
            $table->string('type');
            $table->string('status')->default('draft');
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->unsignedInteger('price')->nullable();
            $table->unsignedSmallInteger('bedrooms')->nullable();
            $table->unsignedSmallInteger('bathrooms')->nullable();
            $table->unsignedInteger('area_m2')->nullable();
            $table->string('property_type')->nullable();
            $table->string('category')->nullable();
            $table->json('amenities')->nullable();
            $table->json('images')->nullable();
            $table->string('ai_verification_status')->default('not_submitted');
            $table->json('ai_verification_report')->nullable();
            $table->uuid('ai_verification_request_id')->nullable();
            $table->timestamp('ai_verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('auth_users', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('email')->nullable();
            $table->boolean('is_super_admin')->default(false);
        });

        Schema::create('public_host_verifications', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('user_id');
            $table->string('status');
            $table->timestamps();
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
        Schema::dropIfExists('public_host_verifications');
        Schema::dropIfExists('public_reviews');
        Schema::dropIfExists('public_profiles');
        Schema::dropIfExists('public_listings');
        Schema::dropIfExists('auth_users');
        parent::tearDown();
    }

    public function test_admin_can_publish_stay_without_waiting_for_ai_and_invalidates_pending_review(): void
    {
        DB::table('auth_users')->insert([
            'id' => 'admin-1', 'email' => 'admin@example.test', 'is_super_admin' => true,
        ]);
        $listingId = (string) Str::uuid();
        DB::table('public_listings')->insert([
            'id' => $listingId, 'host_id' => 'host-1', 'type' => 'stay', 'status' => 'draft',
            'title' => 'Awaiting AI', 'ai_verification_status' => 'pending',
            'ai_verification_request_id' => (string) Str::uuid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(User::findOrFail('admin-1'), 'sanctum')
            ->patchJson('/api/v1/admin/listings/'.$listingId.'/status', ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.ai_verification_status', 'admin_approved')
            ->assertJsonPath('data.ai_verification_request_id', null);

        $this->assertDatabaseHas('public_listings', [
            'id' => $listingId, 'status' => 'active',
            'ai_verification_status' => 'admin_approved', 'ai_verification_request_id' => null,
        ]);

        $this->getJson('/api/v1/listings?type=stay')
            ->assertOk()
            ->assertJsonPath('data.0.id', $listingId)
            ->assertJsonPath('data.0.ai_verification_status', 'admin_approved');
    }

    public function test_submission_sends_request_id_and_does_not_overwrite_an_immediate_callback(): void
    {
        config([
            'services.property_ai.webhook_url' => 'https://n8n.example.test/property-review',
            'services.property_ai.callback_secret' => 'test-callback-secret',
        ]);
        DB::table('auth_users')->insert([
            'id' => 'host-1', 'email' => 'host@example.test',
        ]);
        $listing = new Listing;
        $listing->forceFill([
            'id' => (string) Str::uuid(), 'host_id' => 'host-1', 'type' => 'stay',
            'title' => 'Rural home', 'description' => 'A test property.', 'city' => 'Fayoum',
            'address' => 'Test address', 'price' => 1000, 'bedrooms' => 2, 'bathrooms' => 1,
            'area_m2' => 80, 'property_type' => 'farm', 'amenities' => [],
            'images' => ['https://images.example.test/1.jpg'], 'status' => 'draft',
            'ai_verification_status' => 'not_submitted',
        ])->save();
        DB::table('public_host_verifications')->insert([
            'id' => (string) Str::uuid(), 'user_id' => 'host-1', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Http::fake(function ($request) use ($listing) {
            $callback = $this->withHeaders([
                'X-Property-AI-Key' => 'test-callback-secret',
                'X-Property-AI-Request' => $request['request_id'],
            ])
                ->patchJson("/api/properties/{$listing->id}/review", [
                    'request_id' => $request['request_id'],
                    'status' => 'approved',
                    'report' => [
                        'decision' => 'approved', 'confidence' => 0.95,
                        'summary' => 'Verified.', 'issues' => [],
                    ],
                ]);
            $callback->assertOk();

            return Http::response(['accepted' => true], 202);
        });

        $this->assertTrue(app(PropertyAiVerificationService::class)->submit($listing->refresh()));
        $this->assertDatabaseHas('public_listings', [
            'id' => $listing->id,
            'ai_verification_status' => 'approved',
            'ai_verification_request_id' => null,
            'status' => 'active',
        ]);
        Http::assertSent(fn ($request) => $request->hasHeader('X-Property-AI-Key', 'test-callback-secret')
            && $request->hasHeader('X-Property-AI-Request', $request['request_id'])
            && $request['property_id'] === $listing->id);
    }

    public function test_current_request_can_approve_once_and_duplicate_callback_is_rejected(): void
    {
        $requestId = (string) Str::uuid();
        $listingId = (string) Str::uuid();
        DB::table('public_listings')->insert([
            'id' => $listingId,
            'host_id' => 'host-1',
            'type' => 'stay',
            'status' => 'draft',
            'ai_verification_status' => 'pending',
            'ai_verification_request_id' => $requestId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('public_host_verifications')->insert([
            'id' => (string) Str::uuid(), 'user_id' => 'host-1', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $callback = [
            'request_id' => $requestId,
            'status' => 'approved',
            'report' => [
                'decision' => 'approved', 'confidence' => 0.95, 'summary' => 'Verified.',
                'issues' => [],
            ],
        ];

        $this->withHeaders([
            'X-Property-AI-Key' => 'test-callback-secret',
            'X-Property-AI-Request' => $callback['request_id'],
        ])
            ->patchJson("/api/properties/{$listingId}/review", $callback)
            ->assertOk()
            ->assertJsonPath('data.ai_verification_status', 'approved')
            ->assertJsonPath('data.status', 'active');

        $this->withHeaders([
            'X-Property-AI-Key' => 'test-callback-secret',
            'X-Property-AI-Request' => $callback['request_id'],
        ])
            ->patchJson("/api/properties/{$listingId}/review", $callback)
            ->assertStatus(409);
    }

    public function test_current_request_can_reject_and_keep_the_stay_unpublished(): void
    {
        $requestId = (string) Str::uuid();
        $listingId = (string) Str::uuid();
        DB::table('public_listings')->insert([
            'id' => $listingId,
            'host_id' => 'host-1',
            'type' => 'stay',
            'status' => 'draft',
            'ai_verification_status' => 'pending',
            'ai_verification_request_id' => $requestId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payload = [
            'request_id' => $requestId,
            'status' => 'rejected',
            'report' => [
                'decision' => 'rejected', 'confidence' => 0.2,
                'summary' => 'Synthetic rejection for a test listing.', 'issues' => [],
            ],
        ];

        $this->withHeaders([
            'X-Property-AI-Key' => 'test-callback-secret',
            'X-Property-AI-Request' => $requestId,
        ])
            ->patchJson("/api/properties/{$listingId}/review", $payload)
            ->assertOk()
            ->assertJsonPath('data.ai_verification_status', 'rejected')
            ->assertJsonPath('data.status', 'draft');

        $this->assertDatabaseHas('public_listings', [
            'id' => $listingId,
            'ai_verification_status' => 'rejected',
            'ai_verification_request_id' => null,
            'status' => 'draft',
        ]);
    }

    public function test_approved_stay_remains_unpublished_until_host_verification_is_approved(): void
    {
        $requestId = (string) Str::uuid();
        $listingId = (string) Str::uuid();
        DB::table('public_listings')->insert([
            'id' => $listingId,
            'host_id' => 'host-unverified',
            'type' => 'stay',
            'status' => 'draft',
            'ai_verification_status' => 'pending',
            'ai_verification_request_id' => $requestId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeaders([
            'X-Property-AI-Key' => 'test-callback-secret',
            'X-Property-AI-Request' => $requestId,
        ])
            ->patchJson("/api/properties/{$listingId}/review", [
                'request_id' => $requestId,
                'status' => 'approved',
                'report' => [
                    'decision' => 'approved', 'confidence' => 0.95,
                    'summary' => 'Synthetic approval for an unverified host.', 'issues' => [],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.ai_verification_status', 'approved')
            ->assertJsonPath('data.status', 'draft');
    }

    public function test_public_and_host_scoped_catalogs_only_return_active_ai_approved_stays(): void
    {
        $approvedId = (string) Str::uuid();
        $rejectedId = (string) Str::uuid();
        $pendingId = (string) Str::uuid();
        foreach ([
            [$approvedId, 'active', 'approved'],
            [$rejectedId, 'draft', 'rejected'],
            [$pendingId, 'draft', 'pending'],
        ] as [$id, $status, $verificationStatus]) {
            DB::table('public_listings')->insert([
                'id' => $id,
                'host_id' => 'host-1',
                'type' => 'stay',
                'status' => $status,
                'ai_verification_status' => $verificationStatus,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $publicIds = collect($this->getJson('/api/v1/listings')->assertOk()->json('data'))
            ->pluck('id')->all();
        $hostScopedIds = collect($this->getJson('/api/v1/hosts/host-1/listings')->assertOk()->json('data'))
            ->pluck('id')->all();

        $this->assertSame([$approvedId], $publicIds);
        $this->assertSame([$approvedId], $hostScopedIds);
    }

    public function test_callback_for_an_old_request_cannot_change_the_current_submission(): void
    {
        $currentRequestId = (string) Str::uuid();
        $listingId = (string) Str::uuid();
        DB::table('public_listings')->insert([
            'id' => $listingId,
            'host_id' => 'host-1',
            'type' => 'stay',
            'status' => 'draft',
            'ai_verification_status' => 'pending',
            'ai_verification_request_id' => $currentRequestId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $oldRequestId = (string) Str::uuid();
        $this->withHeaders([
            'X-Property-AI-Key' => 'test-callback-secret',
            'X-Property-AI-Request' => $oldRequestId,
        ])
            ->patchJson("/api/properties/{$listingId}/review", [
                'request_id' => $oldRequestId,
                'status' => 'approved',
                'report' => [
                    'decision' => 'approved', 'confidence' => 0.95, 'summary' => 'Verified.',
                    'issues' => [],
                ],
            ])
            ->assertStatus(409);

        $this->assertDatabaseHas('public_listings', [
            'id' => $listingId,
            'ai_verification_status' => 'pending',
            'ai_verification_request_id' => $currentRequestId,
            'status' => 'draft',
        ]);
    }

    public function test_missing_or_invalid_request_ids_are_rejected_before_applying_a_report(): void
    {
        $requestId = (string) Str::uuid();
        $listingId = (string) Str::uuid();
        DB::table('public_listings')->insert([
            'id' => $listingId,
            'host_id' => 'host-1',
            'type' => 'stay',
            'status' => 'draft',
            'ai_verification_status' => 'pending',
            'ai_verification_request_id' => $requestId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payload = [
            'status' => 'approved',
            'report' => [
                'decision' => 'approved', 'confidence' => 0.95, 'summary' => 'Verified.',
                'issues' => [],
            ],
        ];

        $this->withHeader('X-Property-AI-Key', 'test-callback-secret')
            ->patchJson("/api/properties/{$listingId}/review", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request_id']);

        $payload['request_id'] = 'not-a-uuid';
        $this->withHeader('X-Property-AI-Key', 'test-callback-secret')
            ->patchJson("/api/properties/{$listingId}/review", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request_id']);

        $payload['request_id'] = $requestId;
        $this->withHeaders([
            'X-Property-AI-Key' => 'test-callback-secret',
            'X-Property-AI-Request' => (string) Str::uuid(),
        ])
            ->patchJson("/api/properties/{$listingId}/review", $payload)
            ->assertUnprocessable();

        $this->withHeader('X-Property-AI-Key', 'test-callback-secret')
            ->patchJson("/api/properties/{$listingId}/review", $payload)
            ->assertUnprocessable();

        $this->assertDatabaseHas('public_listings', [
            'id' => $listingId,
            'ai_verification_status' => 'pending',
            'ai_verification_request_id' => $requestId,
            'status' => 'draft',
        ]);
    }

    public function test_delayed_callback_cannot_overwrite_a_newer_completed_review(): void
    {
        $oldRequestId = (string) Str::uuid();
        $listingId = (string) Str::uuid();
        DB::table('public_listings')->insert([
            'id' => $listingId,
            'host_id' => 'host-1',
            'type' => 'stay',
            'status' => 'draft',
            'ai_verification_status' => 'rejected',
            'ai_verification_report' => json_encode(['summary' => 'Newer review rejected this property.']),
            'ai_verification_request_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeaders([
            'X-Property-AI-Key' => 'test-callback-secret',
            'X-Property-AI-Request' => $oldRequestId,
        ])
            ->patchJson("/api/properties/{$listingId}/review", [
                'request_id' => $oldRequestId,
                'status' => 'approved',
                'report' => [
                    'decision' => 'approved', 'confidence' => 0.95, 'summary' => 'Old response.',
                    'issues' => [],
                ],
            ])
            ->assertStatus(409);

        $this->assertDatabaseHas('public_listings', [
            'id' => $listingId,
            'ai_verification_status' => 'rejected',
            'ai_verification_request_id' => null,
            'status' => 'draft',
        ]);
    }
}
