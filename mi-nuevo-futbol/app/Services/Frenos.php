<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Límites de intentos que nunca tumban la página. Los contadores viven en la caché; si el hosting no deja
 * escribirla (pasó en Vercel), el límite simplemente no se aplica y el error se registra: es mejor un freno
 * menos que un login o un formulario de reservas que responde con error 500.
 */
class Frenos
{
    public static function demasiados(string $clave, int $max): bool
    {
        return self::seguro(fn () => RateLimiter::tooManyAttempts($clave, $max), false);
    }

    public static function espera(string ...$claves): int
    {
        return self::seguro(fn () => max(array_map(fn ($c) => RateLimiter::availableIn($c), $claves)), 60);
    }

    public static function sumar(string $clave, int $segundos): void
    {
        self::seguro(fn () => RateLimiter::hit($clave, $segundos), null);
    }

    public static function limpiar(string $clave): void
    {
        self::seguro(fn () => RateLimiter::clear($clave), null);
    }

    public static function seguro(Closure $accion, mixed $siFalla): mixed
    {
        try {
            return $accion();
        } catch (Throwable $e) {
            report($e);

            return $siFalla;
        }
    }
}
