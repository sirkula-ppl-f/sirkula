<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        // NFR-007: checkout dibatasi 30 kali per menit per pengguna.
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(30)
            ->by('checkout|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('listing-upload', fn (Request $request) => Limit::perMinute(30)
            ->by('listing-upload:'.($request->user()?->id ?? $request->ip())));

        View::composer('components.layouts.app', function ($view) {
            /** @var User|null $user */
            $user = Auth::user();

            $view->with(
                'unreadNotificationCount',
                $user ? $user->unreadNotifications()->count() : 0
            );
        });
    }
}
