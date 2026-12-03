<?php

namespace Tests\Unit\Security;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Every API error is rendered as {success: false, message, errors?, code?}
 * with the messages defined in docs/ARCHITECTURE.md §4 and no internals leaked.
 */
class ExceptionEnvelopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->prefix('api/envelope-test')->group(function (): void {
            Route::get('forbidden', fn () => throw new AuthorizationException);
            Route::get('csrf', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
            Route::get('crash', fn () => throw new RuntimeException('database password is hunter2'));
            Route::get('throttled', fn () => response()->json(['success' => true]))->middleware('throttle:1,1');
            Route::get('users/{user}', fn (User $user) => $user->id);
        });
    }

    public function test_401_unauthenticated(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertExactJson(['success' => false, 'message' => 'Unauthenticated.']);
    }

    public function test_403_forbidden(): void
    {
        $this->getJson('/api/envelope-test/forbidden')
            ->assertStatus(403)
            ->assertExactJson(['success' => false, 'message' => 'This action is unauthorized.']);
    }

    public function test_404_unknown_route_and_missing_model(): void
    {
        $this->getJson('/api/v1/definitely-not-a-route')
            ->assertStatus(404)
            ->assertExactJson(['success' => false, 'message' => 'Resource not found.']);

        $this->getJson('/api/envelope-test/users/424242')
            ->assertStatus(404)
            ->assertExactJson(['success' => false, 'message' => 'Resource not found.']);
    }

    public function test_405_method_not_allowed(): void
    {
        $this->getJson('/api/v1/auth/login')
            ->assertStatus(405)
            ->assertExactJson(['success' => false, 'message' => 'Method not allowed.']);
    }

    public function test_419_csrf_mismatch(): void
    {
        $this->getJson('/api/envelope-test/csrf')
            ->assertStatus(419)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'CSRF token mismatch. Please refresh and try again.');
    }

    public function test_422_validation(): void
    {
        $response = $this->postJson('/api/v1/auth/login', []);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message', 'errors' => ['email', 'password']]);
        $this->assertIsString($response->json('message'));
    }

    public function test_429_too_many_requests(): void
    {
        $this->getJson('/api/envelope-test/throttled')->assertOk();

        $this->getJson('/api/envelope-test/throttled')
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertExactJson(['success' => false, 'message' => 'Too many requests. Please slow down and try again shortly.']);
    }

    public function test_500_hides_internals_when_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $response = $this->getJson('/api/envelope-test/crash');

        $response->assertStatus(500)->assertExactJson(['success' => false, 'message' => 'Server error. Please try again later.']);
        $this->assertStringNotContainsString('hunter2', $response->getContent());
        $this->assertStringNotContainsString('RuntimeException', $response->getContent());
    }

    public function test_500_includes_debug_details_only_when_debug_is_on(): void
    {
        config(['app.debug' => true]);

        $this->getJson('/api/envelope-test/crash')
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('debug.exception', RuntimeException::class);
    }

    public function test_api_routes_render_json_even_without_an_accept_header(): void
    {
        $this->get('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', 'Unauthenticated.');
    }
}
