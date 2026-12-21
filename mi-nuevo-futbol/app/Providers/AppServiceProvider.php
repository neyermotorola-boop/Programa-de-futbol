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
        // Reservas del público: tope por conexión, para que nadie llene la agenda de un negocio con datos falsos
        RateLimiter::for('reservas', fn (Request $request) => Limit::perHour(10)->by($request->ip())->response(
            fn () => back()->withErrors(['telefono' => 'Hiciste muchas reservas seguidas. Espera un rato o comunícate directamente con el negocio.'])->withInput()
        ));

        // Consultas de horarios libres: generosas para una persona, pero frenan a los robots
        RateLimiter::for('disponibilidad', fn (Request $request) => Limit::perMinute(90)->by($request->ip()));
    }
}
