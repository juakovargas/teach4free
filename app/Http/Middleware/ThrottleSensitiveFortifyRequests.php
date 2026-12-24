<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ThrottleSensitiveFortifyRequests
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();

        if (! $request->isMethod('POST') || ! in_array($routeName, [
            'register.store',
            'password.email',
            'password.update',
        ], true)) {
            return $next($request);
        }

        [$maxAttempts, $decaySeconds] = match ($routeName) {
            'register.store' => [5, 300],
            default => [6, 300],
        };

        $email = Str::lower((string) $request->input('email', 'guest'));
        $key = 'fortify-sensitive|'.$routeName.'|'.Str::transliterate($email).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            abort(429, __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => max(1, (int) ceil($seconds / 60)),
            ]));
        }

        RateLimiter::hit($key, $decaySeconds);

        return $next($request);
    }
}
