<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
        // General-purpose limiter for every /api/* route. Applied to the
        // whole `api` middleware group via bootstrap/app.php's
        // ->withMiddleware(fn ($m) => $m->throttleApi()), so it covers every
        // route registered through routes/api.php automatically, including
        // ones added later.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Stricter limiter for the two credential-guessing-prone endpoints
        // (register, login). Keyed by IP only since there's no authenticated
        // user yet at these routes. Applied explicitly via
        // ->middleware('throttle:auth') on those two routes in routes/api.php.
        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });
    }
}
