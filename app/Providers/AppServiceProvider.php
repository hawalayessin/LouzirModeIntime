<?php

namespace App\Providers;

use Barryvdh\Debugbar\Facades\Debugbar;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (! app()->environment('local') || ! class_exists(Debugbar::class)) {
            return;
        }

        $allowedIPs = array_map('trim', explode(',', (string) config('app.debug_allowed_ips')));

        $allowedIPs = array_filter($allowedIPs);

        if (empty($allowedIPs)) {
            return;
        }

        if (in_array(Request::ip(), $allowedIPs)) {
            Debugbar::enable();
        } else {
            Debugbar::disable();
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('louzir-login', function (HttpRequest $request) {
            $identity = hash('sha256', mb_strtolower(trim((string) $request->input('email'))));

            return [
                Limit::perMinute(60)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('account:'.$request->ip().':'.$identity),
            ];
        });

        RateLimiter::for('louzir-mail', fn (HttpRequest $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('louzir-two-factor', fn (HttpRequest $request) => Limit::perMinute(5)->by($request->ip().':'.auth('admin')->id()));

        RateLimiter::for('louzir-push', fn (HttpRequest $request) => Limit::perMinute(20)->by($request->ip()));

        ParallelTesting::setUpTestDatabase(function (string $database, int $token) {
            Artisan::call('db:seed');
        });
    }
}
