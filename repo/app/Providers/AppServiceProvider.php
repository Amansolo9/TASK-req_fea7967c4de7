<?php

namespace App\Providers;

use App\Services\Auth\MeridianTokenGuard;
use App\Support\FieldMasker;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FieldMasker::class);
    }

    public function boot(): void
    {
        \App\Support\AssertSecrets::check();

        Auth::extend('meridian-token', function ($app, $name, array $config) {
            $provider = Auth::createUserProvider($config['provider']);
            return new MeridianTokenGuard($provider, $app['request']);
        });
    }
}
