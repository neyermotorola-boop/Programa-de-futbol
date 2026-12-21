<?php

namespace App\Http\Controllers;

use App\Models\ParqueaderoHistorial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Registro de actividad del parqueadero: solo lo ve el dueño (los operadores no). */
class ParqueaderoHistorialController extends Controller
{
    public function index(Request $request)
    {
        $dueno = Auth::user();
        abort_unless($dueno && $dueno->esParqueadero() && ! $dueno->esOperador(), 403);

        $accion = array_key_exists($request->query('accion'), ParqueaderoHistorial::ACCIONES) ? $request->query('accion') : null;
        $busqueda = mb_substr(trim((string) $request->query('q', '')), 0, 40);

        $movimientos = ParqueaderoHistorial::with('actor')
            ->where('user_id', $dueno->id)
            ->when($accion, fn ($q) => $q->where('accion', $accion))
            ->when($busqueda !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('placa', 'like', '%' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $busqueda)) . '%')
                ->orWhere('detalle', 'like', '%' . $busqueda . '%')))
            ->orderByDesc('id')
            ->simplePaginate(50)
            ->withQueryString();

        return view('parqueadero.historial', [
            'negocio' => $dueno,
            'movimientos' => $movimientos,
            'accion' => $accion,
            'busqueda' => $busqueda,
        ]);
    }
}
