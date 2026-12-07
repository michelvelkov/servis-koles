<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        RateLimiter::for('workshop-login', function (Request $request): array {
            $email = $request->input('email');
            $account = hash('sha256', is_string($email) ? Str::lower(trim($email)) : '');
            $ip = $request->ip();

            return [
                Limit::perMinute(20)->by('ip:' . $ip),
                Limit::perMinute(5)->by('account:' . $ip . '|' . $account),
            ];
        });
    }
}
