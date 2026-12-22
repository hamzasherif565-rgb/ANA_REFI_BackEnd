<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('public_bookings', function (Blueprint $table) {
            $table->string('qr_token', 64)->nullable()->unique();
            $table->timestamp('verified_at')->nullable();
        });
        DB::table('public_bookings')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table('public_bookings')->where('id', $row->id)->update(['qr_token' => Str::random(48)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('public_bookings', function (Blueprint $table) {
            $table->dropUnique(['qr_token']);
            $table->dropColumn(['qr_token', 'verified_at']);
        });
    }
};
