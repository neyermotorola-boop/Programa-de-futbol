<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El panel del parqueadero es solo de cuentas de parqueadero: quien es de canchas, de un salón
 * o del super admin y entra a una de sus URLs, se le lleva a su propio panel.
 */
class SoloParqueadero
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario && ($usuario->es_superadmin || ! $usuario->esParqueadero())) {
            return redirect()->route($usuario->rutaPanel());
        }

        return $next($request);
    }
}
