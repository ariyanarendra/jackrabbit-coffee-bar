<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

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
        RateLimiter::for('per-klien', function (Request $request): Limit {
            $klien = $request->attributes->get('klien');

            $kunci = $klien === null
                ? 'ip:'.$request->ip()
                : 'klien:'.$klien;

            return Limit::perMinute((int) config('oidc.batas_per_menit'))
                ->by($kunci);
        });
    }
}
