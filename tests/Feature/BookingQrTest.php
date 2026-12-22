<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class BookingQrTest extends TestCase
{
    public function test_host_can_verify_a_confirmed_booking_once(): void
    {
        Schema::create('auth_users', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->boolean('is_super_admin')->default(false);
            $table->timestamps();
        });
        Schema::create('public_user_roles', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->string('role');
        });
        Schema::create('public_listings', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->string('title');
            $table->text('images')->nullable();
            $table->string('image_url')->nullable();
        });
        Schema::create('public_bookings', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->char('host_id', 36);
            $table->char('item_id', 36);
            $table->char('listing_id', 36)->nullable();
            $table->string('item_type');
            $table->string('status');
            $table->integer('amount');
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_21_000002_add_booking_qr.php'))->up();
        $host = User::create(['id' => (string) Str::uuid()]);
        DB::table('public_user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $host->id, 'role' => 'host']);
        $item = (string) Str::uuid();
        DB::table('public_listings')->insert(['id' => $item, 'title' => 'Visit']);
        $attributes = ['user_id' => (string) Str::uuid(), 'host_id' => $host->id,
            'item_id' => $item, 'listing_id' => $item, 'item_type' => 'experience', 'status' => 'confirmed', 'amount' => 0];
        $booking = Booking::create($attributes);
        $other = Booking::create($attributes);
        $this->assertNotSame($booking->qr_token, $other->qr_token);
        $this->actingAs($host, 'sanctum')->postJson('/api/v1/host/bookings/verify-qr', ['qr_token' => $booking->qr_token])
            ->assertOk()->assertJsonPath('data.id', $booking->id);
        $this->assertNotNull($booking->refresh()->verified_at);
        $this->postJson('/api/v1/host/bookings/verify-qr', ['qr_token' => $booking->qr_token])->assertStatus(422);
    }
}
