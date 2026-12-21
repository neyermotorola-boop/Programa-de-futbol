<?php

namespace App\Http\Controllers;

use App\Services\Frenos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Cambio de contraseña de la propia cuenta: obligatorio en el primer ingreso y opcional después. */
class ClaveController extends Controller
{
    public function mostrar()
    {
        $usuario = Auth::user();
        $dueno = $usuario->esOperador() ? $usuario->dueno : $usuario;

        return view('auth.cambiar-clave', [
            'usuario' => $usuario,
            'negocio' => $dueno,
            'obligatorio' => (bool) $usuario->debe_cambiar_clave,
        ]);
    }

    public function actualizar(Request $request)
    {
        $usuario = Auth::user();

        // Freno por si alguien con la sesión abierta intenta adivinar la contraseña actual
        $clave = 'clave:' . $usuario->id;
        if (Frenos::demasiados($clave, 5)) {
            return back()->withErrors(['actual' => 'Demasiados intentos. Espera ' . Frenos::espera($clave) . ' segundos.']);
        }

        $data = $request->validate([
            'actual' => ['required', 'string'],
            'nueva' => ['required', 'string', 'min:8', 'confirmed', 'different:actual'],
        ], [
            'nueva.min' => 'La contraseña nueva debe tener al menos 8 caracteres.',
            'nueva.confirmed' => 'La confirmación no coincide con la contraseña nueva.',
            'nueva.different' => 'La contraseña nueva debe ser distinta a la actual.',
        ]);

        if (! Hash::check($data['actual'], $usuario->password)) {
            Frenos::sumar($clave, 300);

            return back()->withErrors(['actual' => 'La contraseña actual no es correcta.']);
        }

        $usuario->forceFill([
            'password' => Hash::make($data['nueva']),
            'debe_cambiar_clave' => false,
            'remember_token' => Str::random(60),
        ])->save();
        Frenos::limpiar($clave);

        // Las demás sesiones abiertas con la clave anterior se cierran; esta sigue
        if (config('session.driver') === 'database') {
            DB::table('sessions')->where('user_id', $usuario->id)->where('id', '!=', $request->session()->getId())->delete();
        }
        $request->session()->regenerate();

        return redirect()->route($usuario->rutaPanel())->with('exito', 'Listo: tu contraseña quedó cambiada. Solo tú la conoces.');
    }
}
