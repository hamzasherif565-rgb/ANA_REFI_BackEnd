<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ProductionUrlTest extends TestCase
{
    public function test_production_generated_urls_use_https(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        (new AppServiceProvider($this->app))->boot();

        $this->assertSame('https://localhost/api/v1/volunteers?page=1', URL::to('/api/v1/volunteers?page=1'));

        URL::forceScheme(null);
    }

    public function test_api_pagination_links_follow_the_https_forwarded_scheme(): void
    {
        Schema::create('public_competitions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('status');
            $table->boolean('featured')->default(false);
            $table->timestamp('starts_at')->nullable();
        });

        $response = $this->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'ana-refi-backend.ethiodeploy.xyz',
        ])->getJson('/api/v1/competitions');

        $response->assertOk();
        $this->assertStringStartsWith(
            'https://ana-refi-backend.ethiodeploy.xyz/api/v1/competitions?',
            $response->json('links.first'),
        );
    }
}
