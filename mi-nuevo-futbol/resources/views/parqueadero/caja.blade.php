@extends('layouts.app')

@section('title', 'Caja')

@section('nav')
    @include('partials.nav-parqueadero', ['negocio' => $negocio, 'activo' => 'caja'])
@endsection

@php
    use App\Models\ParqueaderoIngreso;
    $dinero = fn ($v) => '$ ' . number_format((float) $v, 0, ',', '.');
    $metodos = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia'];
@endphp

@push('styles')
<style>
    .caja-filtros { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin-bottom: 18px; }
    .caja-filtros .campo { margin: 0; }
    .caja-filtros input { width: auto; }
    .caja-resumen { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 18px; }
    .caja-dato { padding: 14px 16px; border-radius: 16px; background: var(--superficie); border: 1px solid var(--borde); }
    .caja-dato small { display: block; font-size: 11px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; color: var(--muted); margin-bottom: 4px; }
    .caja-dato b { font-family: var(--fuente-titulo); font-size: 22px; font-variant-numeric: tabular-nums; }
    .caja-dato.total { background: linear-gradient(160deg, color-mix(in srgb, var(--floodlight) 14%, var(--superficie)), var(--superficie)); }
    .tabla-caja { width: 100%; border-collapse: collapse; font-size: 14px; }
    .tabla-caja th { text-align: left; font-size: 11px; letter-spacing: 1px; text-transform: uppercase; color: var(--muted); padding: 8px 10px; white-space: nowrap; }
    .tabla-caja td { padding: 10px; border-top: 1px solid var(--borde); vertical-align: middle; }
    .tabla-caja .num, .tabla-caja th.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .tabla-caja tfoot td { font-weight: 700; border-top: 2px solid var(--borde-fuerte); }
    .tabla-scroll { overflow-x: auto; }
    .placa-c { font-weight: 800; letter-spacing: 1px; }
    .nota-c { display: block; font-size: 12px; color: var(--muted); }
    .acciones-c { display: flex; gap: 6px; justify-content: flex-end; }
    .acciones-c form { margin: 0; }
    .lista-corr { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; font-size: 14px; }
    .lista-corr li { padding: 10px 12px; border-radius: 12px; background: var(--superficie-alta); }
    .lista-corr small { color: var(--muted); display: block; }
    @media print { .topbar, .caja-filtros, .acciones-c, .enlace-volver, .no-imprimir { display: none !important; } }
</style>
@endpush

@section('content')
    <a href="{{ route('parqueadero.index') }}" class="enlace-volver no-imprimir"><x-icon name="arrow-left" size="16" /> Volver al parqueadero</a>
    <div class="page-head">
        <div>
            <h1>{{ $esOperador ? 'Mi caja' : 'Caja' }}</h1>
            <p class="sub">
                {{ $esOperador ? 'Lo que cobraste tú' : 'Lo cobrado por tu equipo' }}
                el {{ \Carbon\Carbon::parse($fecha)->locale('es')->translatedFormat('l j \d\e F') }}, de {{ $desde }} a {{ $hasta }}.
                Cambia las horas para ver un turno.
            </p>
        </div>
    </div>

    @if (session('exito'))
        <div class="alerta alerta-exito" role="status"><x-icon name="check-circle" /> <div>{{ session('exito') }}</div></div>
    @endif
    @if ($errors->any())
        <div class="alerta alerta-error" role="alert"><x-icon name="alert-circle" /> <div>@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div></div>
    @endif

    <form method="GET" action="{{ route('parqueadero.caja') }}" class="caja-filtros">
        <div class="campo"><label for="fecha">Día</label><div class="control"><x-icon name="calendar" /><input type="date" id="fecha" name="fecha" value="{{ $fecha }}" max="{{ now(ParqueaderoIngreso::ZONA)->format('Y-m-d') }}"></div></div>
        <div class="campo"><label for="desde">Desde</label><div class="control"><x-icon name="clock" /><input type="time" id="desde" name="desde" value="{{ $desde }}"></div></div>
        <div class="campo"><label for="hasta">Hasta</label><div class="control"><x-icon name="clock" /><input type="time" id="hasta" name="hasta" value="{{ $hasta }}"></div></div>
        <button type="submit" class="btn btn-primary"><x-icon name="search" size="16" /> Ver caja</button>
        @unless ($esHoy && $desde === '00:00' && $hasta === '23:59')
            <a href="{{ route('parqueadero.caja') }}" class="btn btn-suave">Hoy completo</a>
        @endunless
        <button type="button" class="btn btn-secondary" onclick="window.print()"><x-icon name="receipt" size="16" /> Imprimir</button>
    </form>

    <div class="caja-resumen">
        <div class="caja-dato total"><small>Total cobrado</small><b>{{ $dinero($totales['total']) }}</b></div>
        <div class="caja-dato"><small>En efectivo</small><b>{{ $dinero($totales['efectivo']) }}</b></div>
        <div class="caja-dato"><small>Por transferencia</small><b>{{ $dinero($totales['transferencia']) }}</b></div>
        <div class="caja-dato"><small>Descuentos dados</small><b>{{ $dinero($totales['descuentos']) }}</b></div>
        <div class="caja-dato"><small>Salidas</small><b>{{ $totales['salidas'] }}</b></div>
        @if ($mensualidades)
            <div class="caja-dato"><small>Mensualidades pagadas</small><b>{{ $dinero($mensualidades['valor']) }}</b><span class="nota-c">{{ $mensualidades['cantidad'] }} {{ $mensualidades['cantidad'] === 1 ? 'pago' : 'pagos' }} (aparte del total)</span></div>
        @endif
    </div>

    <section class="tarjeta" style="margin-bottom:18px">
        <div class="tarjeta-titulo"><span class="ico-caja"><x-icon name="users" /></span><h2>{{ $esOperador ? 'Mi turno' : 'Por operador' }} <small>El efectivo es lo que debe haber en la caja física</small></h2></div>
        @if ($porOperador->isEmpty())
            <div class="sin-items">No hay cobros en este horario.</div>
        @else
            <div class="tabla-scroll">
                <table class="tabla-caja">
                    <thead><tr><th>Quién cobró</th><th class="num">Salidas</th><th class="num">Efectivo</th><th class="num">Transferencia</th><th class="num">Descuentos</th><th class="num">Total</th></tr></thead>
                    <tbody>
                        @foreach ($porOperador as $o)
                            <tr>
                                <td><b>{{ $o['nombre'] }}</b>@if ($o['cortesias'] || $o['mensualidad'])<span class="nota-c">@if ($o['cortesias']){{ $o['cortesias'] }} {{ $o['cortesias'] === 1 ? 'cortesía' : 'cortesías' }}@endif @if ($o['cortesias'] && $o['mensualidad']) · @endif @if ($o['mensualidad']){{ $o['mensualidad'] }} con mensualidad @endif</span>@endif</td>
                                <td class="num">{{ $o['salidas'] }}</td>
                                <td class="num">{{ $dinero($o['efectivo']) }}</td>
                                <td class="num">{{ $dinero($o['transferencia']) }}</td>
                                <td class="num">{{ $o['descuentos'] > 0 ? $dinero($o['descuentos']) : '—' }}</td>
                                <td class="num"><b>{{ $dinero($o['total']) }}</b></td>
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($porOperador->count() > 1)
                        <tfoot><tr><td>Total</td><td class="num">{{ $totales['salidas'] }}</td><td class="num">{{ $dinero($totales['efectivo']) }}</td><td class="num">{{ $dinero($totales['transferencia']) }}</td><td class="num">{{ $totales['descuentos'] > 0 ? $dinero($totales['descuentos']) : '—' }}</td><td class="num">{{ $dinero($totales['total']) }}</td></tr></tfoot>
                    @endif
                </table>
            </div>
        @endif
    </section>

    @if ($correcciones->isNotEmpty())
        <section class="tarjeta" style="margin-bottom:18px">
            <div class="tarjeta-titulo"><span class="ico-caja"><x-icon name="alert-circle" /></span><h2>Anulaciones y correcciones <small>Movimientos que cambian el dinero de este horario</small></h2></div>
            <ul class="lista-corr">
                @foreach ($correcciones as $c)
                    <li><b>{{ $c->placa }}</b> · {{ $c->detalle }}<small>{{ $c->fechaLocal()->format('h:i a') }} · {{ $c->actor?->name ?? 'Usuario eliminado' }}</small></li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="tarjeta">
        <div class="tarjeta-titulo"><span class="ico-caja"><x-icon name="receipt" /></span><h2>Salidas <small>{{ $salidas->count() }} en este horario</small></h2></div>
        @if ($salidas->isEmpty())
            <div class="sin-items">No hay salidas en este horario.</div>
        @else
            <div class="tabla-scroll">
                <table class="tabla-caja">
                    <thead><tr><th>Placa</th><th>Salió</th><th>Tiempo</th><th>Cobró</th><th>Pago</th><th class="num">Valor</th><th class="no-imprimir"></th></tr></thead>
                    <tbody>
                        @foreach ($salidas as $s)
                            <tr>
                                <td><span class="placa-c">{{ $s->placa }}</span><span class="nota-c">{{ $s->vehiculo }}</span></td>
                                <td class="num" style="text-align:left">{{ $s->salidaLocal()->format('h:i a') }}</td>
                                <td>{{ ParqueaderoIngreso::textoDuracion($s->minutos) }}</td>
                                <td>{{ $s->cobrador?->name ?? 'Sin registro' }}</td>
                                <td>
                                    @if ($s->tarifa_tipo === 'mensualidad') Mensualidad
                                    @elseif ((float) $s->valor_cobrado == 0.0 && (float) $s->descuento > 0) Cortesía
                                    @else {{ $metodos[$s->metodo_pago] ?? 'Efectivo' }}
                                    @endif
                                    @if ((float) $s->descuento > 0)<span class="nota-c" title="{{ $s->motivo_descuento }}">Descuento {{ $dinero($s->descuento) }}: {{ $s->motivo_descuento }}</span>@endif
                                </td>
                                <td class="num"><b>{{ $dinero($s->valor_cobrado) }}</b></td>
                                <td class="no-imprimir">
                                    <div class="acciones-c">
                                        <a href="{{ route('parqueadero.recibo', $s) }}" class="btn btn-secondary btn-sm" title="Volver a mostrar e imprimir el comprobante"><x-icon name="receipt" size="15" /> Recibo</a>
                                        @unless ($esOperador)
                                            <form method="POST" action="{{ route('parqueadero.reabrir', $s) }}" data-placa="{{ $s->placa }}" class="form-reabrir">
                                                @csrf
                                                <input type="hidden" name="motivo" value="">
                                                <button type="submit" class="btn btn-danger btn-sm" title="Deshacer esta salida (solo las últimas 24 horas)">Deshacer</button>
                                            </form>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('.form-reabrir').forEach(f => f.addEventListener('submit', e => {
        const motivo = prompt('Deshacer la salida de ' + f.dataset.placa + '. El vehículo vuelve a quedar dentro y se anula su cobro.\n\nEscribe el motivo:');
        if (!motivo || !motivo.trim()) { e.preventDefault(); return; }
        f.elements.motivo.value = motivo.trim();
    }));
</script>
@endpush
