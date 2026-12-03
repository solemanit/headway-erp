<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\RolePolicy;
use App\Services\Auth\LoginActivityRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureRateLimiting();
        $this->configurePasswordResetLinks();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Super Admins may do everything; Spatie roles use App\Policies\RolePolicy
     * (App\Models\* policies are auto-discovered).
     */
    protected function configureAuthorization(): void
    {
        Gate::before(fn (mixed $user, string $ability): ?bool => $user instanceof User && $user->isSuperAdmin() ? true : null);

        Gate::policy(Role::class, RolePolicy::class);
    }

    /**
     * Named rate limiters (docs/ARCHITECTURE.md §4). Exceeding one renders the
     * standard 429 error envelope.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::lower(trim(is_string($request->input('email')) ? $request->input('email') : ''));

            return Limit::perMinute(5)
                ->by(Str::transliterate($email).'|'.$request->ip())
                ->response(fn (Request $request, array $headers) => app(LoginActivityRecorder::class)->throttledResponse($request, $headers));
        });

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)->by($this->throttleKey($request)));

        RateLimiter::for('financial', fn (Request $request): Limit => Limit::perMinute(30)->by($this->throttleKey($request)));

        RateLimiter::for('uploads', fn (Request $request): Limit => Limit::perMinute(20)->by($this->throttleKey($request)));
    }

    /** Password reset emails link into the SPA: {FRONTEND_URL}/reset-password?token=...&email=... */
    protected function configurePasswordResetLinks(): void
    {
        ResetPassword::createUrlUsing(fn (mixed $notifiable, string $token): string => rtrim((string) config('app.frontend_url'), '/')
            .'/reset-password?'.http_build_query([
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], '', '&', PHP_QUERY_RFC3986));
    }

    private function throttleKey(Request $request): string
    {
        $userId = $request->user()?->getAuthIdentifier();

        return $userId !== null ? 'user:'.$userId : 'ip:'.$request->ip();
    }
}
