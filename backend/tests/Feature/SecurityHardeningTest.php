<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\BranchSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(BranchSeeder::class);
        $this->seed(UserSeeder::class);
        RateLimiter::clear(md5('loginbrute@folium.org|127.0.0.1'));
    }

    #[Test]
    public function api_responses_include_baseline_security_headers(): void
    {
        $response = $this->getJson('/api/v1/languages');

        $response->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');
    }

    #[Test]
    public function auth_endpoints_include_no_store_cache_control_header(): void
    {
        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(401)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
    }

    #[Test]
    public function cors_allows_configured_origin_and_exposes_search_headers(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/works');

        $response->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
        $this->assertNotSame('*', $response->headers->get('Access-Control-Allow-Origin'));

        $getResponse = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
        ])->getJson('/api/v1/works');

        $exposed = (string) $getResponse->headers->get('Access-Control-Expose-Headers');
        $this->assertStringContainsString('X-Search-Engine', $exposed);
        $this->assertStringContainsString('X-Search-Fallback', $exposed);
    }

    #[Test]
    public function cors_rejects_arbitrary_unlisted_origin(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'https://evil.example.com',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/works');

        $this->assertNull($response->headers->get('Access-Control-Allow-Origin'));
    }

    #[Test]
    public function login_endpoint_is_rate_limited_after_five_attempts(): void
    {
        $payload = [
            'email' => 'brute@folium.org',
            'password' => 'wrong-password',
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->postJson('/api/v1/auth/login', $payload);
            $response->assertStatus(422);
        }

        $throttled = $this->postJson('/api/v1/auth/login', $payload);
        $throttled->assertStatus(429)
            ->assertJsonPath('status', 'too_many_requests');
    }
}
