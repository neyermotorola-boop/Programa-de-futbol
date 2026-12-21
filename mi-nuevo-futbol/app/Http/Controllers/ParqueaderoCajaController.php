<?php

namespace App\Http\Controllers;

use App\Models\MensualidadPago;
use App\Models\ParqueaderoHistorial;
use App\Models\ParqueaderoIngreso;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Caja del parqueadero: lo cobrado en un día (y en el turno que se elija), por operador y por forma de pago.
 * El dueño ve a todo su equipo; cada operador ve solo lo que cobró él, para cuadrar su turno.
 */
class ParqueaderoCajaController extends Controller
{
    public function index(Request $request)
    {
        $usuario = Auth::user();
        abort_unless($usuario && $usuario->esParqueadero(), 403);

        $esOperador = $usuario->esOperador();
        $negocio = $esOperador ? $usuario->dueno : $usuario;

        $hoy = now(ParqueaderoIngreso::ZONA)->format('Y-m-d');
        $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('fecha')) ? $request->query('fecha') : $hoy;
        $desde = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $request->query('desde')) ? $request->query('desde') : '00:00';
        $hasta = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $request->query('hasta')) ? $request->query('hasta') : '23:59';

        $inicio = Carbon::parse("$fecha $desde", ParqueaderoIngreso::ZONA)->utc();
        $fin = Carbon::parse("$fecha $hasta", ParqueaderoIngreso::ZONA)->second(59)->utc();

        $salidas = $negocio->parqueaderoIngresos()->with('cobrador')
            ->whereNotNull('salida')
            ->whereBetween('salida', [$inicio, $fin])
            ->when($esOperador, fn ($q) => $q->where('cobrado_por', $usuario->id))
            ->orderBy('salida')
            ->get();

        // Una fila por quien cobró. Lo cobrado antes de que existiera la forma de pago cuenta como efectivo
        $porOperador = $salidas->groupBy('cobrado_por')->map(function ($grupo) {
            $conCobro = fn ($s) => (float) $s->valor_cobrado > 0;

            return [
                'nombre' => $grupo->first()->cobrador?->name ?? 'Sin registro',
                'salidas' => $grupo->count(),
                'efectivo' => (float) $grupo->filter($conCobro)->filter(fn ($s) => $s->metodo_pago !== 'transferencia')->sum('valor_cobrado'),
                'transferencia' => (float) $grupo->where('metodo_pago', 'transferencia')->sum('valor_cobrado'),
                'descuentos' => (float) $grupo->sum('descuento'),
                'cortesias' => $grupo->filter(fn ($s) => (float) $s->descuento > 0 && (float) $s->valor_cobrado == 0.0)->count(),
                'mensualidad' => $grupo->where('tarifa_tipo', 'mensualidad')->count(),
                'total' => (float) $grupo->sum('valor_cobrado'),
            ];
        })->sortByDesc('total')->values();

        $totales = [
            'salidas' => $porOperador->sum('salidas'),
            'efectivo' => $porOperador->sum('efectivo'),
            'transferencia' => $porOperador->sum('transferencia'),
            'descuentos' => $porOperador->sum('descuentos'),
            'total' => $porOperador->sum('total'),
        ];

        // Lo que solo mira el dueño: mensualidades cobradas y movimientos que cambian el dinero
        $mensualidades = null;
        $correcciones = collect();
        if (! $esOperador) {
            $pagos = MensualidadPago::where('user_id', $negocio->id)->whereBetween('created_at', [$inicio, $fin])->get();
            $mensualidades = ['cantidad' => $pagos->count(), 'valor' => (float) $pagos->sum('valor')];
            $correcciones = ParqueaderoHistorial::with('actor')->where('user_id', $negocio->id)
                ->whereIn('accion', ['anulacion', 'correccion'])->whereBetween('created_at', [$inicio, $fin])
                ->orderBy('id')->limit(30)->get();
        }

        return view('parqueadero.caja', [
            'negocio' => $negocio,
            'esOperador' => $esOperador,
            'fecha' => $fecha,
            'desde' => $desde,
            'hasta' => $hasta,
            'esHoy' => $fecha === $hoy,
            'salidas' => $salidas,
            'porOperador' => $porOperador,
            'totales' => $totales,
            'mensualidades' => $mensualidades,
            'correcciones' => $correcciones,
        ]);
    }
}
