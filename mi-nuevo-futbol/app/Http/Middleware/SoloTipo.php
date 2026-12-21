<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pantallas y acciones que solo existen para un tipo de negocio (canchas, salón o parqueadero):
 * quien es de otro tipo y entra por su dirección va a su propio panel.
 * Uso: ->middleware('solo.tipo:canchas')
 */
class SoloTipo
{
    public function handle(Request $request, Closure $next, string ...$tipos): Response
    {
        $usuario = $request->user();

        if ($usuario && ($usuario->es_superadmin || ! in_array($usuario->tipo_negocio, $tipos, true))) {
            return redirect()->route($usuario->rutaPanel());
        }

        return $next($request);
    }
}
