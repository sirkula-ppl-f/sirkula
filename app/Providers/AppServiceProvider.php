<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // NFR-007: peninjauan listing dibatasi 30 kali per menit per peninjau.
        RateLimiter::for('listing-review', fn (Request $request) => Limit::perMinute(30)
            ->by('listing-review|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // NFR-007: checkout dibatasi 10 kali per menit per pengguna.
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(10)
            ->by('checkout|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        View::composer('components.layouts.app', function ($view) {
            $view->with(
                'unreadNotificationCount',
                auth()->check() ? auth()->user()->unreadNotifications()->count() : 0
            );
        });
    }
}
