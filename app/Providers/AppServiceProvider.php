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
        // Cada lectura cuesta (CPU con el OCR, dinero con RAD): el escáner se limita por usuario.
        // Una foto trae varios documentos y cada uno es una lectura: el límite de lecturas es más alto que el de fotos.
        foreach (['clasificador' => 10, 'escaner' => 40] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)
                ->by($name.'|'.$request->user()->id)
                ->response(fn () => response()->json([
                    'detail' => 'Hiciste muchos escaneos seguidos. Espera un minuto e inténtalo de nuevo.',
                ], 429)));
        }
    }
}
