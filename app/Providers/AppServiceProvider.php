<?php

namespace App\Providers;

use App\Notifications\Channels\ResilientMailChannel;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MailChannel::class, ResilientMailChannel::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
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
     * Configure pragmatic launch rate limits for sensitive public actions.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('auth-social', fn (Request $request) => Limit::perMinute(12)->by($this->rateLimitKey($request, 'auth-social')));
        RateLimiter::for('applications', fn (Request $request) => Limit::perMinute(12)->by($this->rateLimitKey($request, 'applications')));
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(30)->by($this->rateLimitKey($request, 'messages')));
        RateLimiter::for('reports', fn (Request $request) => Limit::perMinute(6)->by($this->rateLimitKey($request, 'reports')));
        RateLimiter::for('reviews', fn (Request $request) => Limit::perMinute(8)->by($this->rateLimitKey($request, 'reviews')));
        RateLimiter::for('open-session-actions', fn (Request $request) => Limit::perMinute(15)->by($this->rateLimitKey($request, 'open-sessions')));
        RateLimiter::for('teacher-verification', fn (Request $request) => Limit::perHour(3)->by($this->rateLimitKey($request, 'teacher-verification')));
    }

    protected function rateLimitKey(Request $request, string $bucket): string
    {
        $actor = $request->user()
            ? 'user:'.$request->user()->id
            : 'ip:'.$request->ip();

        return $bucket.'|'.$actor;
    }
}
