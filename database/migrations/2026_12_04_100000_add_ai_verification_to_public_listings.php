<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_listings', function (Blueprint $table): void {
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->unsignedSmallInteger('bedrooms')->nullable();
            $table->unsignedSmallInteger('bathrooms')->nullable();
            $table->unsignedInteger('area_m2')->nullable();
            $table->string('property_type')->nullable();
            $table->json('amenities')->nullable();
            $table->string('ai_verification_status', 24)->default('not_submitted')->index();
            $table->json('ai_verification_report')->nullable();
            $table->timestamp('ai_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('public_listings', function (Blueprint $table): void {
            $table->dropIndex(['ai_verification_status']);
            $table->dropColumn([
                'city', 'address', 'bedrooms', 'bathrooms', 'area_m2', 'property_type',
                'amenities', 'ai_verification_status', 'ai_verification_report', 'ai_verified_at',
            ]);
        });
    }
};
