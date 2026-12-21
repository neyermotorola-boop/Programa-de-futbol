@extends('layouts.app')

@section('title', 'Historial de actividad')

@section('nav')
    @include('partials.nav-parqueadero', ['negocio' => $negocio, 'activo' => 'historial'])
@endsection

@push('styles')
<style>
    .filtros-hist { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 18px; align-items: center; }
    .filtros-hist form { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 0; }
    .filtros-hist select, .filtros-hist input[type=search] { width: auto; min-width: 180px; }
    .tabla-hist { width: 100%; border-collapse: collapse; font-size: 14px; }
    .tabla-hist th { text-align: left; font-size: 11px; letter-spacing: 1px; text-transform: uppercase; color: var(--muted); padding: 8px 10px; }
    .tabla-hist td { padding: 11px 10px; border-top: 1px solid var(--borde); vertical-align: top; }
    .tabla-hist .cuando { white-space: nowrap; color: var(--texto-suave); font-variant-numeric: tabular-nums; }
    .tabla-hist .placa { font-weight: 700; letter-spacing: 1px; }
    .etq-hist { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; background: color-mix(in srgb, var(--linea) 8%, transparent); color: var(--texto-suave); white-space: nowrap; }
    .etq-hist.anulacion { background: color-mix(in srgb, var(--error) 16%, transparent); color: var(--error); }
    .rol-hist { color: var(--muted); font-size: 12px; }
    @media (max-width: 720px) { .tabla-hist thead { display: none; } .tabla-hist tr { display: block; border-top: 1px solid var(--borde); padding: 10px 0; } .tabla-hist td { display: block; border: 0; padding: 2px 4px; } }
</style>
@endpush

@section('content')
    <a href="{{ route('parqueadero.index') }}" class="enlace-volver"><x-icon name="arrow-left" size="16" /> Volver al parqueadero</a>
    <div class="page-head">
        <div>
            <h1>Historial de actividad</h1>
            <p class="sub">Quién hizo cada cosa en tu parqueadero: ingresos, cobros, anulaciones, cambios de tarifa, mensualidades y equipo. Solo lo ves tú.</p>
        </div>
    </div>

    <section class="tarjeta">
        <div class="filtros-hist">
            <form method="GET" action="{{ route('parqueadero.historial') }}">
                <select name="accion" aria-label="Tipo de movimiento" onchange="this.form.submit()">
                    <option value="">Todos los movimientos</option>
                    @foreach (\App\Models\ParqueaderoHistorial::ACCIONES as $clave => $nombre)
                        <option value="{{ $clave }}" @selected($accion === $clave)>{{ $nombre }}</option>
                    @endforeach
                </select>
                <input type="search" name="q" value="{{ $busqueda }}" placeholder="Buscar placa o detalle" aria-label="Buscar placa o detalle">
                <button type="submit" class="btn btn-secondary btn-sm"><x-icon name="search" size="15" /> Buscar</button>
                @if ($accion || $busqueda !== '')<a href="{{ route('parqueadero.historial') }}" class="btn btn-suave btn-sm">Quitar filtros</a>@endif
            </form>
        </div>

        @if ($movimientos->isEmpty())
            <div class="vacio"><div class="ico-caja"><x-icon name="inbox" size="26" /></div><strong>Todavía no hay movimientos</strong>Cuando se registren ingresos, cobros y cambios, aparecerán aquí.</div>
        @else
            <table class="tabla-hist">
                <thead><tr><th>Cuándo</th><th>Quién</th><th>Qué</th><th>Detalle</th></tr></thead>
                <tbody>
                @foreach ($movimientos as $m)
                    <tr>
                        <td class="cuando">{{ $m->fechaLocal()->format('d/m/Y h:i a') }}</td>
                        <td>{{ $m->actor?->name ?? 'Usuario eliminado' }}@if ($m->actor?->esOperador())<div class="rol-hist">Operador</div>@elseif ($m->actor)<div class="rol-hist">Dueño</div>@endif</td>
                        <td><span class="etq-hist {{ $m->accion }}">{{ \App\Models\ParqueaderoHistorial::ACCIONES[$m->accion] ?? $m->accion }}</span></td>
                        <td>@if ($m->placa)<span class="placa">{{ $m->placa }}</span> · @endif{{ $m->detalle }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if ($movimientos->previousPageUrl() || $movimientos->nextPageUrl())
                <div style="display:flex; gap:10px; justify-content:space-between; margin-top:16px">
                    @if ($movimientos->previousPageUrl())<a href="{{ $movimientos->previousPageUrl() }}" class="btn btn-secondary btn-sm"><x-icon name="arrow-left" size="15" /> Más recientes</a>@else<span></span>@endif
                    @if ($movimientos->nextPageUrl())<a href="{{ $movimientos->nextPageUrl() }}" class="btn btn-secondary btn-sm">Más antiguos <x-icon name="arrow-right" size="15" /></a>@endif
                </div>
            @endif
        @endif
    </section>
@endsection
