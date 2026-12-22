<?php

namespace App\Providers;

use App\Http\Middleware\StartAuthenticationSession;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\ServiceProvider;

class AuthSessionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Both the web group and Sanctum's stateful API resolve this middleware.
        $this->app->singleton(StartSession::class, fn ($app) =>
            new StartAuthenticationSession($app['session'], fn () => $app->make(Factory::class)));
    }
}
