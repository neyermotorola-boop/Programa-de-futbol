<?php

namespace App\Http\Middleware;

use App\Services\Frenos;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Como "throttle", pero si la caché falla deja pasar la petición en vez de responder con error 500.
 * Los límites se definen en AppServiceProvider (RateLimiter::for).
 */
class LimiteSeguro
{
    public function handle(Request $request, Closure $next, string $nombre): Response
    {
        $bloqueo = Frenos::seguro(function () use ($request, $nombre) {
            $limite = RateLimiter::limiter($nombre)($request);
            $clave = $nombre . ':' . $limite->key;

            if (RateLimiter::tooManyAttempts($clave, $limite->maxAttempts)) {
                $respuesta = $limite->responseCallback;

                return $respuesta
                    ? $respuesta($request, [])
                    : response('Demasiadas solicitudes. Espera un momento.', 429, ['Retry-After' => RateLimiter::availableIn($clave)]);
            }

            RateLimiter::hit($clave, $limite->decaySeconds);

            return null;
        }, null);

        return $bloqueo ?? $next($request);
    }
}
