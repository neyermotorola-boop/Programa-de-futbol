<?php

namespace App\Http\Controllers;

use App\Models\ParqueaderoHistorial;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * El dueño del parqueadero crea y administra a sus operadores: empleados que solo
 * registran ingresos y salidas, sin acceso a tarifas, métricas ni historial.
 */
class ParqueaderoEquipoController extends Controller
{
    /** Solo el dueño de un parqueadero (no un operador) administra el equipo. */
    private function dueno(): User
    {
        $usuario = Auth::user();
        abort_unless($usuario && $usuario->esParqueadero() && ! $usuario->esOperador(), 403);

        return $usuario;
    }

    private function delEquipo(User $operador): void
    {
        abort_unless($operador->negocio_id === $this->dueno()->id, 404);
    }

    /** El dueño decide si sus operadores pueden aplicar descuentos y cortesías al cobrar. */
    public function ajustes(Request $request)
    {
        $dueno = $this->dueno();
        $permite = $request->boolean('permite_descuento_operadores');
        $dueno->update(['permite_descuento_operadores' => $permite]);
        ParqueaderoHistorial::registrar($dueno, 'equipo', ($permite ? 'Permitió' : 'Quitó el permiso a') . ' los operadores para aplicar descuentos y cortesías');

        return redirect()->to(route('parqueadero.index') . '#equipo')
            ->with('exito', $permite ? 'Tus operadores ahora pueden aplicar descuentos y cortesías (con motivo).' : 'Solo tú puedes aplicar descuentos y cortesías.');
    }

    public function crear(Request $request)
    {
        $dueno = $this->dueno();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $operador = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'tipo_negocio' => 'parqueadero',
            'negocio_id' => $dueno->id,
            'debe_cambiar_clave' => true,
        ]);

        ParqueaderoHistorial::registrar($dueno, 'equipo', "Creó al operador {$operador->name} ({$operador->email})");

        return redirect()->to(route('parqueadero.index') . '#equipo')
            ->with('exito', "Operador {$data['name']} creado. Entrará con {$data['email']} y la contraseña que le diste, y en su primer ingreso tendrá que crear la suya.");
    }

    /** Activa o desactiva a un operador. Desactivado: no entra y se le cierra la sesión abierta. */
    public function estado(User $operador)
    {
        $this->delEquipo($operador);

        $operador->update(['activo' => ! $operador->activo]);
        ParqueaderoHistorial::registrar($this->dueno(), 'equipo', ($operador->activo ? 'Activó' : 'Desactivó') . " al operador {$operador->name}");

        if (! $operador->activo) {
            DB::table('sessions')->where('user_id', $operador->id)->delete();
        }

        return redirect()->to(route('parqueadero.index') . '#equipo')
            ->with('exito', $operador->activo ? "{$operador->name} fue activado." : "{$operador->name} fue desactivado y ya no puede entrar. Su historial se conserva.");
    }

    public function clave(Request $request, User $operador)
    {
        $this->delEquipo($operador);

        $data = $request->validate(['password' => ['required', 'string', 'min:8']]);

        $operador->update(['password' => Hash::make($data['password']), 'remember_token' => null, 'debe_cambiar_clave' => true]);
        DB::table('sessions')->where('user_id', $operador->id)->delete();
        ParqueaderoHistorial::registrar($this->dueno(), 'equipo', "Cambió la contraseña del operador {$operador->name}");

        return redirect()->to(route('parqueadero.index') . '#equipo')
            ->with('exito', "Se cambió la contraseña de {$operador->name}. En su próximo ingreso tendrá que crear una propia.");
    }
}
