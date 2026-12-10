<?php

namespace App\Providers;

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

        View::composer('components.layouts.app', function ($view) {
            $view->with(
                'unreadNotificationCount',
                auth()->check() ? auth()->user()->unreadNotifications()->count() : 0
            );
        });
    }
}
