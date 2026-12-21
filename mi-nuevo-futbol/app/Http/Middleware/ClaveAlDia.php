<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una cuenta con contraseña temporal (entregada por el super admin o por el dueño del parqueadero) no puede usar
 * nada del sistema hasta cambiarla por una propia: así solo su titular la conoce.
 */
class ClaveAlDia
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->debe_cambiar_clave && ! $request->routeIs('clave.*')) {
            return redirect()->route('clave.cambiar');
        }

        return $next($request);
    }
}
