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
        // Cada lectura de OCR cuesta segundos de CPU: el escáner público se limita por IP.
        RateLimiter::for('escaner', fn (Request $request) => Limit::perMinute(10)
            ->by($request->ip())
            ->response(fn () => response()->json([
                'detail' => 'Hiciste muchos escaneos seguidos. Espera un minuto e inténtalo de nuevo.',
            ], 429)));
    }
}
