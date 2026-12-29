<?php

namespace App\Http\Controllers;

use App\Models\Mensualidad;
use App\Models\ParqueaderoHistorial;
use App\Models\ParqueaderoIngreso;
use App\Models\TipoVehiculo;
use App\Services\Tarifa;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ParqueaderoController extends Controller
{
    /**
     * El parqueadero con el que se trabaja: el del dueño, o el de su dueño si quien entró es un operador.
     * Solo los usuarios de parqueadero entran a este panel.
     */
    private function negocio()
    {
        $usuario = Auth::user();
        abort_unless($usuario && $usuario->esParqueadero(), 403);

        return $usuario->esOperador() ? $usuario->dueno : $usuario;
    }

    /** Tarifas, anulaciones y demás ajustes son solo del dueño: un operador solo registra ingresos y salidas. */
    private function soloDueno(): void
    {
        abort_if(Auth::user()->esOperador(), 403, 'Esta acción es solo para el dueño del parqueadero.');
    }

    private function propio($modelo): void
    {
        abort_unless($modelo->user_id === $this->negocio()->id, 404);
    }

    /**
     * Panel: carros dentro ahora, formulario de ingreso, y resumen/historial del día.
     */
    public function index(Request $request)
    {
        $negocio = $this->negocio();

        $fecha = $request->query('fecha');
        $fecha = $fecha && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : now(ParqueaderoIngreso::ZONA)->format('Y-m-d');

        // El día se cuenta en hora local, pero se guarda en UTC
        $desde = Carbon::parse($fecha, ParqueaderoIngreso::ZONA)->startOfDay()->utc();
        $hasta = $desde->copy()->addDay();

        $tipos = $negocio->tiposVehiculo()->get();
        $dentro = $negocio->parqueaderoIngresos()->with('tipo')->dentro()->orderBy('entrada')->get();

        // El operador no ve el historial ni lo recaudado: solo el dueño
        $esOperador = Auth::user()->esOperador();
        $salidas = $esOperador ? collect() : $negocio->parqueaderoIngresos()->with('cobrador')
            ->whereNotNull('salida')
            ->where('salida', '>=', $desde)->where('salida', '<', $hasta)
            ->orderByDesc('salida')
            ->get();

        // Cuántos hay dentro de cada tipo (para el cupo) y lo que valdría la salida ahora mismo
        $ocupacion = $dentro->groupBy('tipo_id')->map->count();
        $valoresAhora = $dentro->mapWithKeys(fn ($c) => [$c->id => $this->cobroAhora($c)['valor']]);

        return view('parqueadero.index', [
            'ocupacion' => $ocupacion,
            'valoresAhora' => $valoresAhora,
            'puedeDescontar' => $this->puedeDescontar(),
            'negocio' => $negocio,
            'esOperador' => $esOperador,
            'operadores' => $esOperador ? collect() : $negocio->operadores()->get(),
            'mensualidades' => $esOperador ? collect() : $negocio->mensualidades()->with('pagos')->get(),
            'tipos' => $tipos,
            'dentro' => $dentro,
            'salidas' => $salidas,
            'fecha' => $fecha,
            'esHoy' => $fecha === now(ParqueaderoIngreso::ZONA)->format('Y-m-d'),
            'recaudado' => $salidas->sum('valor_cobrado'),
        ]);
    }

    /**
     * Registra la entrada de un vehículo. La hora de ingreso es la del momento en que se anota.
     */
    public function ingresar(Request $request)
    {
        $negocio = $this->negocio();

        $data = $request->validate([
            'placa' => ['required', 'string', 'max:12'],
            'tipo_id' => ['required', 'integer'],
        ]);

        $tipo = $negocio->tiposVehiculo()->find($data['tipo_id']);
        if (! $tipo) {
            return back()->withErrors(['tipo_id' => 'Elige un tipo de vehículo válido.'])->withInput();
        }

        // Cupo máximo de este tipo de vehículo
        if ($tipo->cupo) {
            $dentroDelTipo = $negocio->parqueaderoIngresos()->dentro()->where('tipo_id', $tipo->id)->count();
            if ($dentroDelTipo >= $tipo->cupo) {
                return back()->withErrors(['tipo_id' => "No hay cupo para {$tipo->nombre}: ya hay {$dentroDelTipo} dentro y el máximo es {$tipo->cupo}."])->withInput();
            }
        }

        // Una cicla puede no tener placa: se anota un número o nombre para reconocerla
        $placa = ParqueaderoIngreso::normalizarPlaca($data['placa']);
        if ($placa === '') {
            return back()->withErrors(['placa' => 'Escribe la placa (o un código para reconocer el vehículo).'])->withInput();
        }

        if ($negocio->parqueaderoIngresos()->dentro()->where('placa', $placa)->exists()) {
            return back()->withErrors(['placa' => "El vehículo {$placa} ya está dentro del parqueadero."])->withInput();
        }

        // ¿Tiene mensualidad? Vigente: entra y sale sin cobro. Vencida: se cobra la tarifa normal y se avisa.
        $mensualidad = $negocio->mensualidades()->where('placa', $placa)->where('activa', true)->first();
        $vigente = $mensualidad?->vigente() ? $mensualidad : null;

        $ingreso = $negocio->parqueaderoIngresos()->create([
            'placa' => $placa,
            'tipo_id' => $tipo->id,
            'mensualidad_id' => $vigente?->id,
            'vehiculo' => $tipo->nombre,
            'registrado_por' => Auth::id(),
            'entrada' => now(),
        ]);

        ParqueaderoHistorial::registrar($negocio, 'ingreso', "Entró {$tipo->nombre}" . ($vigente ? ' con mensualidad vigente' : ''), $placa);

        $respuesta = redirect()->route('parqueadero.index')
            ->with('exito', "Ingreso registrado: {$tipo->nombre} {$placa}.")
            ->with('recibo', $this->ticketIngreso($ingreso));

        if ($vigente) {
            $aviso = "Mensualidad vigente de {$vigente->cliente} hasta el " . $vigente->vence->format('d/m/Y') . ': no se cobra la salida.';
            if ($vigente->diasRestantes() <= Mensualidad::AVISO_DIAS) {
                $aviso .= ' ' . $vigente->textoDias() . ': recuérdale que debe renovarla.';
            }
            $respuesta->with('aviso', $aviso);
        } elseif ($mensualidad) {
            $respuesta->with('aviso', "La mensualidad de {$mensualidad->cliente} venció el " . $mensualidad->vence->format('d/m/Y') . '. Se cobrará la tarifa normal hasta que la renueve.');
        }

        return $respuesta;
    }

    /** Vuelve a mostrar el ticket de un vehículo que sigue dentro, para imprimirlo otra vez. */
    public function ticket(ParqueaderoIngreso $ingreso)
    {
        $this->negocio();
        $this->propio($ingreso);
        abort_if($ingreso->salida, 404);

        return redirect()->route('parqueadero.index')->with('recibo', $this->ticketIngreso($ingreso));
    }

    /** Datos del ticket que se le entrega al cliente al entrar. */
    private function ticketIngreso(ParqueaderoIngreso $ingreso): array
    {
        return [
            'es_ingreso' => true,
            'placa' => $ingreso->placa,
            'vehiculo' => $ingreso->vehiculo,
            'atendio' => $ingreso->registrador?->name,
            'entrada' => $ingreso->entradaLocal()->format('d/m/Y h:i a'),
            'tarifa' => $ingreso->mensualidad_id ? 'Mensualidad vigente' : trim($ingreso->tipo->textoTarifa() . ($ingreso->tipo->textoReglas() ? ' · ' . $ingreso->tipo->textoReglas() : '')),
        ];
    }

    /** ¿Puede quien tiene la sesión abierta aplicar descuentos y cortesías? El dueño siempre; el operador, si el dueño lo permite. */
    private function puedeDescontar(): bool
    {
        $usuario = Auth::user();

        return ! $usuario->esOperador() || (bool) $usuario->dueno?->permite_descuento_operadores;
    }

    /**
     * Lo que valdría la salida de un vehículo que sigue dentro, con las reglas de su tipo.
     *
     * @return array{valor: float, minutos: int, desglose: list<string>, notas: list<string>, mensualidad: bool}
     */
    private function cobroAhora(ParqueaderoIngreso $ingreso): array
    {
        if ($ingreso->mensualidad_id !== null) {
            return ['valor' => 0.0, 'minutos' => $ingreso->minutosTranscurridos(now()), 'desglose' => [], 'notas' => ['Mensualidad vigente: no se cobra'], 'mensualidad' => true];
        }

        return Tarifa::calcular($ingreso->entrada, now(), $ingreso->tipo) + ['mensualidad' => false];
    }

    /** Vista previa del cobro (la usa la ventana de salida): tiempo, valor, reglas aplicadas y permisos. */
    public function cobro(ParqueaderoIngreso $ingreso)
    {
        $this->negocio();
        $this->propio($ingreso);
        abort_if($ingreso->salida, 404);

        $c = $this->cobroAhora($ingreso);

        return response()->json([
            'placa' => $ingreso->placa,
            'vehiculo' => $ingreso->vehiculo,
            'minutos' => $c['minutos'],
            'duracion' => ParqueaderoIngreso::textoDuracion($c['minutos']),
            'valor' => $c['valor'],
            'desglose' => $c['desglose'],
            'notas' => $c['notas'],
            'mensualidad' => $c['mensualidad'],
            'puede_descontar' => $this->puedeDescontar(),
        ]);
    }

    /** Lo que vale la salida ahora de cada vehículo dentro (el panel lo refresca cada medio minuto). */
    public function cobros()
    {
        $negocio = $this->negocio();

        return response()->json($negocio->parqueaderoIngresos()->with('tipo')->dentro()->get()
            ->mapWithKeys(fn ($c) => [$c->id => $this->cobroAhora($c)['valor']]));
    }

    /**
     * Registra la salida: calcula el tiempo y el valor con las reglas de su tipo, aplica el descuento si lo hay
     * (con su motivo) y deja guardado cómo pagó el cliente.
     */
    public function salir(Request $request, ParqueaderoIngreso $ingreso)
    {
        $negocio = $this->negocio();
        $this->propio($ingreso);

        if ($ingreso->salida) {
            return redirect()->route('parqueadero.index')->withErrors(['placa' => 'Esa salida ya estaba registrada.']);
        }

        $data = $request->validate([
            'metodo_pago' => ['nullable', 'in:efectivo,transferencia'],
            'descuento' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'cortesia' => ['nullable', 'boolean'],
            'motivo' => ['nullable', 'string', 'max:120'],
        ]);

        $salida = now();
        $tipo = $ingreso->tipo;
        $conMensualidad = $ingreso->mensualidad_id !== null;
        $calculo = $this->cobroAhora($ingreso);
        $calculado = $calculo['valor'];
        $minutos = $calculo['minutos'];

        // Descuento o cortesía: solo si tiene permiso, con motivo, y nunca por más de lo que vale la salida
        $descuento = $request->boolean('cortesia') ? $calculado : (float) ($data['descuento'] ?? 0);
        $motivo = trim((string) ($data['motivo'] ?? ''));
        if ($descuento > 0) {
            if (! $this->puedeDescontar()) {
                return back()->withErrors(['descuento' => 'Solo el dueño puede aplicar descuentos o cortesías.']);
            }
            if ($motivo === '') {
                return back()->withErrors(['motivo' => 'Escribe el motivo del descuento o la cortesía.'])->withInput();
            }
            if ($descuento > $calculado) {
                return back()->withErrors(['descuento' => 'El descuento no puede ser mayor a lo que vale la salida ($ ' . number_format($calculado, 0, ',', '.') . ').'])->withInput();
            }
        }

        $valor = round($calculado - $descuento, 2);
        $metodo = $valor > 0 ? ($data['metodo_pago'] ?? 'efectivo') : null;

        $ingreso->update([
            'salida' => $salida,
            'minutos' => $minutos,
            'tarifa_tipo' => $conMensualidad ? 'mensualidad' : $tipo->tarifa_tipo,
            'tarifa_valor' => $conMensualidad ? 0 : $tipo->tarifa_valor,
            'tarifa_minuto' => $conMensualidad ? null : $tipo->tarifa_minuto,
            'detalle_cobro' => array_merge($calculo['desglose'], $calculo['notas']),
            'valor_calculado' => $calculado,
            'descuento' => $descuento,
            'motivo_descuento' => $descuento > 0 ? mb_substr($motivo, 0, 120) : null,
            'valor_cobrado' => $valor,
            'metodo_pago' => $metodo,
            'cobrado_por' => Auth::id(),
        ]);

        $detalle = $conMensualidad
            ? 'Salió con mensualidad (sin cobro) tras ' . ParqueaderoIngreso::textoDuracion($minutos)
            : 'Cobró $ ' . number_format($valor, 0, ',', '.') . ($metodo ? " ({$metodo})" : '') . ' por ' . ParqueaderoIngreso::textoDuracion($minutos);
        if ($descuento > 0) {
            $detalle .= ($valor == 0 ? '. Cortesía' : '. Descuento de $ ' . number_format($descuento, 0, ',', '.')) . ": {$motivo}";
        }
        ParqueaderoHistorial::registrar($negocio, 'salida', $detalle, $ingreso->placa);

        return redirect()->route('parqueadero.index')->with('recibo', $this->reciboSalida($ingreso->fresh(['cobrador'])));
    }

    /** Datos del comprobante de salida, armados con lo que quedó guardado (sirve para reimprimirlo cuando se quiera). */
    private function reciboSalida(ParqueaderoIngreso $ingreso): array
    {
        return [
            'placa' => $ingreso->placa,
            'vehiculo' => $ingreso->vehiculo,
            'atendio' => $ingreso->cobrador?->name,
            'entrada' => $ingreso->entradaLocal()->format('d/m/Y h:i a'),
            'salida' => $ingreso->salidaLocal()->format('d/m/Y h:i a'),
            'duracion' => ParqueaderoIngreso::textoDuracion($ingreso->minutos),
            'tarifa' => $ingreso->textoTarifaCobrada(),
            'cuenta' => $ingreso->detalle_cobro ?? [],
            'valor' => (float) $ingreso->valor_cobrado,
            'descuento' => (float) $ingreso->descuento,
            'motivo' => $ingreso->motivo_descuento,
            'metodo' => $ingreso->metodo_pago,
        ];
    }

    /** Vuelve a mostrar el comprobante de una salida ya cobrada. El operador solo el de sus propios cobros de las últimas 24 horas. */
    public function recibo(ParqueaderoIngreso $ingreso)
    {
        $this->negocio();
        $this->propio($ingreso);
        abort_unless($ingreso->salida, 404);

        $usuario = Auth::user();
        if ($usuario->esOperador()) {
            abort_unless($ingreso->cobrado_por === $usuario->id && $ingreso->salida->gt(now()->subDay()), 403);
        }

        return redirect()->route('parqueadero.index')->with('recibo', $this->reciboSalida($ingreso->load('cobrador')));
    }

    /** (Dueño) Corrige la hora de entrada de un vehículo que sigue dentro: por ejemplo, si se anotó tarde. */
    public function corregirEntrada(Request $request, ParqueaderoIngreso $ingreso)
    {
        $this->soloDueno();
        $negocio = $this->negocio();
        $this->propio($ingreso);
        abort_if($ingreso->salida, 403, 'Solo se corrige la entrada de un vehículo que sigue dentro.');

        $data = $request->validate([
            'entrada' => ['required', 'date_format:Y-m-d\\TH:i'],
            'motivo' => ['required', 'string', 'max:120'],
        ]);

        $nueva = Carbon::createFromFormat('Y-m-d\\TH:i', $data['entrada'], ParqueaderoIngreso::ZONA)->utc();
        if ($nueva->gt(now())) {
            return back()->withErrors(['entrada' => 'La hora de entrada no puede ser en el futuro.'])->withInput();
        }
        if ($nueva->lt(now()->subDays(30))) {
            return back()->withErrors(['entrada' => 'La hora de entrada no puede ser de hace más de 30 días.'])->withInput();
        }

        $antes = $ingreso->entradaLocal()->format('d/m/Y h:i a');
        $ingreso->update(['entrada' => $nueva]);
        ParqueaderoHistorial::registrar($negocio, 'correccion', "Cambió la hora de entrada de {$antes} a " . $ingreso->entradaLocal()->format('d/m/Y h:i a') . ". Motivo: {$data['motivo']}", $ingreso->placa);

        return redirect()->route('parqueadero.index')->with('exito', "Hora de entrada de {$ingreso->placa} corregida.");
    }

    /** (Dueño) Deshace una salida cobrada por error: el vehículo vuelve a estar dentro y el cobro se anula. Solo las últimas 24 horas. */
    public function reabrir(Request $request, ParqueaderoIngreso $ingreso)
    {
        $this->soloDueno();
        $negocio = $this->negocio();
        $this->propio($ingreso);
        abort_unless($ingreso->salida, 404);

        $data = $request->validate(['motivo' => ['required', 'string', 'max:120']]);

        if ($ingreso->salida->lt(now()->subDay())) {
            return back()->withErrors(['placa' => 'Solo se puede deshacer una salida de las últimas 24 horas.']);
        }
        if ($negocio->parqueaderoIngresos()->dentro()->where('placa', $ingreso->placa)->exists()) {
            return back()->withErrors(['placa' => "El vehículo {$ingreso->placa} ya volvió a entrar: no se puede deshacer su salida anterior."]);
        }

        $cobrado = (float) $ingreso->valor_cobrado;
        $ingreso->update([
            'salida' => null, 'minutos' => null, 'tarifa_tipo' => null, 'tarifa_valor' => null, 'tarifa_minuto' => null, 'detalle_cobro' => null, 'valor_cobrado' => null, 'cobrado_por' => null,
            'valor_calculado' => null, 'descuento' => 0, 'motivo_descuento' => null, 'metodo_pago' => null,
        ]);
        ParqueaderoHistorial::registrar($negocio, 'correccion', 'Deshizo la salida (se había cobrado $ ' . number_format($cobrado, 0, ',', '.') . "). Motivo: {$data['motivo']}", $ingreso->placa);

        return redirect()->route('parqueadero.index')->with('exito', "Salida de {$ingreso->placa} deshecha: el vehículo volvió a quedar dentro.");
    }

    /** Borra un ingreso anotado por error (solo mientras el vehículo sigue dentro). */
    public function eliminar(ParqueaderoIngreso $ingreso)
    {
        $this->soloDueno();
        $negocio = $this->negocio();
        $this->propio($ingreso);
        abort_if($ingreso->salida, 403, 'Solo se puede anular un ingreso que todavía no tiene salida.');

        ParqueaderoHistorial::registrar($negocio, 'anulacion', "Anuló el ingreso de {$ingreso->vehiculo} que entró el " . $ingreso->entradaLocal()->format('d/m/Y h:i a'), $ingreso->placa);
        $ingreso->delete();

        return redirect()->route('parqueadero.index')->with('exito', "Ingreso de {$ingreso->placa} anulado.");
    }

    private function validarTipo(Request $request): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:30'],
            // Valor de la hora y precio del minuto: basta con uno de los dos
            'tarifa_valor' => ['nullable', 'required_without:tarifa_minuto', 'numeric', 'min:0', 'max:99999999'],
            'tarifa_minuto' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            // Reglas opcionales
            'gracia_minutos' => ['nullable', 'integer', 'min:0', 'max:240'],
            'tope_diario' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'noche_desde' => ['nullable', 'required_with:noche_hasta,noche_valor', 'date_format:H:i'],
            'noche_hasta' => ['nullable', 'required_with:noche_desde,noche_valor', 'date_format:H:i'],
            'noche_valor' => ['nullable', 'required_with:noche_desde,noche_hasta', 'numeric', 'min:0', 'max:99999999'],
            'cupo' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ], [
            'tarifa_valor.required_without' => 'Escribe el valor de la hora, el precio del minuto o los dos.',
            'noche_desde.required_with' => 'Para la tarifa de noche completa llena desde qué hora, hasta qué hora y el valor.',
            'noche_hasta.required_with' => 'Para la tarifa de noche completa llena desde qué hora, hasta qué hora y el valor.',
            'noche_valor.required_with' => 'Para la tarifa de noche completa llena desde qué hora, hasta qué hora y el valor.',
        ]);
    }

    /** Lo validado, listo para guardar: sin reglas vacías y con la gracia en 0 si no se puso. */
    private function datosTipo(Request $request): array
    {
        $d = $this->validarTipo($request);
        $d['gracia_minutos'] = (int) ($d['gracia_minutos'] ?? 0);
        $d['tope_diario'] = ($d['tope_diario'] ?? 0) > 0 ? $d['tope_diario'] : null;
        $d['cupo'] = $d['cupo'] ?? null;
        // Cómo se cobra sale de lo que se llenó: con valor de hora, por hora (más el minuto, si lo puso);
        // solo con precio de minuto, todo por minuto
        $hora = (float) ($d['tarifa_valor'] ?? 0);
        $minuto = (float) ($d['tarifa_minuto'] ?? 0);
        $soloMinuto = $hora <= 0 && $minuto > 0;
        $d['tarifa_tipo'] = $soloMinuto ? 'minuto' : 'hora';
        $d['tarifa_valor'] = $soloMinuto ? $minuto : $hora;
        $d['tarifa_minuto'] = ! $soloMinuto && $minuto > 0 ? $minuto : null;
        $sinNoche = empty($d['noche_desde']) || empty($d['noche_hasta']) || ($d['noche_valor'] ?? 0) <= 0;
        foreach (['noche_desde', 'noche_hasta', 'noche_valor'] as $campo) {
            $d[$campo] = $sinNoche ? null : $d[$campo];
        }

        return $d;
    }

    /** Agrega un tipo de vehículo (carro, moto, cicla, camioneta...) con su tarifa. */
    public function crearTipo(Request $request)
    {
        $this->soloDueno();
        $negocio = $this->negocio();
        $data = $this->datosTipo($request);

        if ($negocio->tiposVehiculo()->whereRaw('lower(nombre) = ?', [mb_strtolower($data['nombre'])])->exists()) {
            return back()->withErrors(['nombre' => "Ya tienes un tipo llamado {$data['nombre']}."])->withInput();
        }

        $negocio->tiposVehiculo()->create($data + ['orden' => ($negocio->tiposVehiculo()->max('orden') ?? 0) + 1]);
        ParqueaderoHistorial::registrar($negocio, 'tarifa', "Creó el tipo {$data['nombre']} a " . TipoVehiculo::describirTarifa($data['tarifa_tipo'], (float) $data['tarifa_valor'], $data['tarifa_minuto']));

        return redirect()->route('parqueadero.index')->with('exito', "Tipo {$data['nombre']} agregado.");
    }

    /** Cambia el nombre o la tarifa de un tipo. Se aplica a las próximas salidas. */
    public function actualizarTipo(Request $request, TipoVehiculo $tipo)
    {
        $this->soloDueno();
        $this->negocio();
        $this->propio($tipo);
        $data = $this->datosTipo($request);

        $repetido = $tipo->usuario->tiposVehiculo()->where('id', '!=', $tipo->id)->whereRaw('lower(nombre) = ?', [mb_strtolower($data['nombre'])])->exists();
        if ($repetido) {
            return back()->withErrors(['nombre' => "Ya tienes un tipo llamado {$data['nombre']}."])->withInput();
        }

        $antes = $tipo->nombre . ' a ' . $tipo->textoTarifa();
        $tipo->update($data);
        ParqueaderoHistorial::registrar($tipo->usuario, 'tarifa', "Cambió {$antes} → {$data['nombre']} a " . $tipo->textoTarifa());
        // Los que están dentro ahora conservan el nombre al día
        $tipo->ingresos()->dentro()->update(['vehiculo' => $data['nombre']]);

        return redirect()->route('parqueadero.index')->with('exito', "Tipo {$tipo->nombre} actualizado. La tarifa se aplica a las próximas salidas.");
    }

    public function eliminarTipo(TipoVehiculo $tipo)
    {
        $this->soloDueno();
        $negocio = $this->negocio();
        $this->propio($tipo);

        if ($tipo->ingresos()->dentro()->exists()) {
            return back()->withErrors(['nombre' => "No puedes eliminar {$tipo->nombre} mientras haya vehículos de ese tipo dentro."]);
        }
        if ($negocio->tiposVehiculo()->count() <= 1) {
            return back()->withErrors(['nombre' => 'Debe quedar al menos un tipo de vehículo.']);
        }

        ParqueaderoHistorial::registrar($negocio, 'tarifa', "Eliminó el tipo {$tipo->nombre}");
        $tipo->delete();

        return redirect()->route('parqueadero.index')->with('exito', "Tipo {$tipo->nombre} eliminado. Su historial se conserva.");
    }
}
