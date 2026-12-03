<?php

namespace Tests\Unit\Auth;

use App\Models\User;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RateLimitersTest extends TestCase
{
    private function limitFor(string $name, Request $request): Limit
    {
        $limit = RateLimiter::limiter($name)($request);
        $this->assertInstanceOf(Limit::class, $limit);

        return $limit;
    }

    public function test_login_limiter_is_5_per_minute_per_lower_cased_email_and_ip(): void
    {
        $request = Request::create('/api/v1/auth/login', 'POST', ['email' => ' Rahim@HeadwayIT.test'], server: ['REMOTE_ADDR' => '203.0.113.9']);

        $limit = $this->limitFor('login', $request);

        $this->assertSame(5, $limit->maxAttempts);
        $this->assertSame(60, $limit->decaySeconds);
        $this->assertSame('rahim@headwayit.test|203.0.113.9', $limit->key);
        $this->assertNotNull($limit->responseCallback);
    }

    public function test_api_financial_and_upload_limiters_key_by_user_or_ip(): void
    {
        $guest = Request::create('/api/v1/courses', server: ['REMOTE_ADDR' => '198.51.100.4']);
        $authenticated = Request::create('/api/v1/courses');
        $user = new User;
        $user->id = 42;
        $authenticated->setUserResolver(fn () => $user);

        $this->assertSame(120, $this->limitFor('api', $guest)->maxAttempts);
        $this->assertSame('ip:198.51.100.4', $this->limitFor('api', $guest)->key);
        $this->assertSame('user:42', $this->limitFor('api', $authenticated)->key);

        $this->assertSame(30, $this->limitFor('financial', $authenticated)->maxAttempts);
        $this->assertSame('user:42', $this->limitFor('financial', $authenticated)->key);

        $this->assertSame(20, $this->limitFor('uploads', $authenticated)->maxAttempts);
        $this->assertSame('user:42', $this->limitFor('uploads', $authenticated)->key);
    }

    public function test_reset_password_link_points_to_the_spa(): void
    {
        config(['app.frontend_url' => 'http://spa.test']);
        $user = new User(['email' => 'a+b@headwayit.test']);

        $url = (new ResetPassword('tok123'))->toMail($user)->actionUrl;

        $this->assertSame('http://spa.test/reset-password?token=tok123&email=a%2Bb%40headwayit.test', $url);
    }

    public function test_policies_are_registered_for_users_and_spatie_roles(): void
    {
        $this->assertInstanceOf(RolePolicy::class, Gate::getPolicyFor(Role::class));
        $this->assertInstanceOf(UserPolicy::class, Gate::getPolicyFor(User::class));
    }

    public function test_password_defaults_are_relaxed_only_outside_production(): void
    {
        $this->assertFalse(app()->isProduction());
        $this->assertTrue(validator(['p' => 'abcdefgh'], ['p' => Password::defaults()])->passes());
        $this->assertTrue(validator(['p' => 'abcdefg'], ['p' => Password::defaults()])->fails());
    }
}
