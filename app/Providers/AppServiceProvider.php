<?php

namespace App\Providers;

use App\Services\Caddy\CaddyRouteManager;
use App\Services\Docker\DockerProxyClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Client Docker/Caddy butuh base URL dari config — tanpa binding ini
        // container tidak bisa me-resolve constructor mereka (Stage 1G).
        $this->app->bind(DockerProxyClient::class, fn () => DockerProxyClient::fromConfig());
        $this->app->bind(CaddyRouteManager::class, fn () => CaddyRouteManager::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
