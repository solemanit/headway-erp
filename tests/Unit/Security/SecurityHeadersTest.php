<?php

namespace Tests\Unit\Security;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_api_responses_carry_security_headers(): void
    {
        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(401)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeaderMissing('Strict-Transport-Security');

        $this->assertStringContainsString('camera=()', (string) $response->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('geolocation=()', (string) $response->headers->get('Permissions-Policy'));
    }

    public function test_non_api_responses_carry_security_headers_too(): void
    {
        $this->get('/up')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_hsts_is_only_sent_over_https(): void
    {
        $this->get('https://headwayit-erp.test/up')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        $this->get('http://headwayit-erp.test/up')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_headers_set_by_a_route_are_not_overridden(): void
    {
        Route::get('/api/security-headers-test', fn () => response('pdf')->header('X-Frame-Options', 'DENY'));

        $this->get('/api/security-headers-test')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_api_routes_are_rate_limited_by_the_api_limiter(): void
    {
        Route::middleware('api')->get('/api/rate-limit-test', fn () => response()->json(['success' => true]));

        $this->getJson('/api/rate-limit-test')
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '120')
            ->assertHeader('X-RateLimit-Remaining', '119');
    }

    public function test_cors_allows_credentials_for_configured_origins_only(): void
    {
        config(['cors.allowed_origins' => ['http://spa.headwayit.test']]);

        $allowed = $this->call('OPTIONS', '/api/v1/auth/login', server: [
            'HTTP_ORIGIN' => 'http://spa.headwayit.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
        $allowed->assertHeader('Access-Control-Allow-Origin', 'http://spa.headwayit.test')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');

        $denied = $this->call('OPTIONS', '/api/v1/auth/login', server: [
            'HTTP_ORIGIN' => 'http://evil.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
        $this->assertNotSame('http://evil.test', $denied->headers->get('Access-Control-Allow-Origin'));
    }
}
