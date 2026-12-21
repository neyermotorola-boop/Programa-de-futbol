@extends('layouts.app')

@section('title', 'Panel del día')

@section('nav')
    @include('partials.nav-negocio', ['negocio' => $negocio, 'activo' => 'admin'])
@endsection

@php
    $dia = \Carbon\Carbon::parse($fecha)->locale('es');
    $pendientes = $reservas->where('estado', '!=', 'confirmada')->count();
    $confirmadas = $reservas->where('estado', 'confirmada')->count();
    $esSalon = $negocio->tipo_negocio === 'salon';
    $iniciales = fn ($nombre) => collect(preg_split('/\s+/', trim($nombre)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    $duracion = function ($ini, $fin) {
        $m = (strtotime($fin) - strtotime($ini)) / 60;
        $h = intdiv($m, 60);
        $r = $m % 60;
        return trim(($h ? $h . ' h ' : '') . ($r ? $r . ' min' : ''));
    };
@endphp

@push('styles')
<style>
    .nueva-reserva summary { display: flex; align-items: center; gap: 12px; cursor: pointer; list-style: none; }
    .nueva-reserva summary::-webkit-details-marker { display: none; }
    .nueva-reserva summary .ico-caja { width: 38px; height: 38px; border-radius: 12px; display: grid; place-items: center; flex: none; background: color-mix(in srgb, var(--primario-vis) 14%, transparent); color: var(--primario-vis); }
    .nueva-reserva summary small { display: block; color: var(--muted); font-size: 13px; margin-top: 2px; }
    .buscador { display: flex; align-items: center; gap: 10px; margin-bottom: 18px; padding: 8px 8px 8px 16px; border-radius: 16px; background: var(--superficie); border: 1px solid var(--borde); color: var(--muted); }
    .buscador input { flex: 1; min-width: 0; border: 0; background: transparent; box-shadow: none; padding: 8px 0; }
    .buscador input:focus { outline: none; box-shadow: none; }
    .resultado-busqueda { color: var(--muted); font-size: 14px; margin: 0 0 14px; }
    .cita.cancelada { opacity: 0.62; }
    .cita.no-asistio { opacity: 0.8; }
    .cita.no-asistio .cita-estado { color: var(--error); }
    .cita.cancelada .cita-estado { color: var(--error); }
    .cita-dur a { color: inherit; text-decoration: underline; }
    .cita-radicado { margin-top: 4px; font-size: 11px; letter-spacing: 0.4px; color: var(--muted); font-variant-numeric: tabular-nums; }
    .selector-fecha { display: flex; align-items: center; gap: 8px; }
    .selector-fecha form { margin: 0; }
    .selector-fecha input[type=date] { width: auto; min-width: 170px; }

    /* ---------- Tarjeta de cita ---------- */
    .citas { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 360px), 1fr)); gap: 18px; }
    .cita {
        position: relative; display: flex; flex-direction: column; gap: 18px; padding: 20px; border-radius: 22px;
        background: linear-gradient(165deg, color-mix(in srgb, var(--superficie-alta) 70%, var(--superficie)), var(--superficie) 60%);
        box-shadow: 0 1px 0 color-mix(in srgb, var(--linea) 7%, transparent) inset, 0 18px 36px -22px rgba(0,0,0,0.55);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .cita:hover { transform: translateY(-3px); box-shadow: 0 1px 0 color-mix(in srgb, var(--linea) 9%, transparent) inset, 0 26px 44px -22px rgba(0,0,0,0.6); }

    .cita-fila { display: flex; gap: 16px; align-items: stretch; }
    .cita-hora {
        flex: none; width: 92px; padding: 14px 8px; border-radius: 18px; text-align: center;
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px;
        background: color-mix(in srgb, var(--turf) 24%, var(--superficie-alta));
    }
    .cita-hora .hh { font-family: var(--fuente-titulo); font-size: 28px; font-weight: 800; letter-spacing: -1px; line-height: 1; font-variant-numeric: tabular-nums; }
    .cita-hora .ap { font-size: 11px; font-weight: 700; letter-spacing: 1.6px; color: var(--primario-vis); }
    .cita-hora .hasta { margin-top: 8px; font-size: 11px; line-height: 1.3; color: var(--muted); font-variant-numeric: tabular-nums; }

    .cita-cuerpo { min-width: 0; flex: 1; display: flex; flex-direction: column; justify-content: center; gap: 2px; }
    .cita-estado { display: inline-flex; align-items: center; gap: 7px; font-size: 11px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; color: var(--acento-vis); margin-bottom: 6px; }
    .cita-estado::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; box-shadow: 0 0 0 4px color-mix(in srgb, currentColor 18%, transparent); }
    .cita.confirmada .cita-estado { color: var(--primario-vis); }
    .cita-nombre { font-family: var(--fuente-titulo); font-size: 18px; font-weight: 700; letter-spacing: -0.3px; line-height: 1.25; overflow-wrap: anywhere; }
    .cita-servicio { color: var(--texto-suave); font-size: 14px; overflow-wrap: anywhere; }
    .cita-dur { color: var(--muted); font-size: 12.5px; margin-top: 2px; }

    .cita-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; }
    .cita-meta .dato {
        display: inline-flex; align-items: center; gap: 7px; min-width: 0; padding: 6px 12px 6px 6px; border-radius: 999px;
        background: color-mix(in srgb, var(--linea) 6%, transparent); font-size: 13px; color: var(--texto-suave); text-decoration: none;
        transition: background 0.15s, color 0.15s;
    }
    .cita-meta a.dato:hover { background: color-mix(in srgb, var(--linea) 11%, transparent); color: var(--linea); }
    .cita-meta .avatar-mini { width: 24px; height: 24px; border-radius: 50%; display: grid; place-items: center; flex: none; font-size: 10.5px; font-weight: 800; letter-spacing: 0.3px; background: var(--turf-claro); color: var(--texto-primario); }
    .cita-meta .ico-mini { width: 24px; height: 24px; border-radius: 50%; display: grid; place-items: center; flex: none; background: color-mix(in srgb, var(--primario-vis) 14%, transparent); color: var(--primario-vis); }
    .cita-meta .dato-diseno img { width: 26px; height: 26px; border-radius: 50%; object-fit: cover; flex: none; }
    .cita-meta .dato span:last-child { overflow-wrap: anywhere; }

    .cita-acciones { display: flex; gap: 10px; align-items: center; }
    .cita-acciones form { margin: 0; display: flex; }
    .cita-acciones .principal { flex: 1; }
    .cita-acciones .principal .btn { width: 100%; }
    .btn-suave { background: color-mix(in srgb, var(--linea) 7%, transparent); color: var(--muted); border: 0; }
    .btn-suave:hover { background: color-mix(in srgb, var(--error) 14%, transparent); color: var(--error); }
    .cita-ok { flex: 1; display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: var(--primario-vis); }

    @media (max-width: 720px) {
        .buscador { flex-wrap: wrap; padding: 10px 12px; }
        .buscador input { flex: 1 1 140px; }
        .buscador .btn { flex: 1 1 auto; }
        .selector-fecha { width: 100%; }
        .selector-fecha form { flex: 1; }
        .selector-fecha input[type=date] { width: 100%; min-width: 0; }
        .cita { padding: 16px; gap: 14px; border-radius: 20px; }
        .cita-hora { width: 78px; }
        .cita-hora .hh { font-size: 24px; }
    }
    @media (max-width: 400px) {
        .cita-fila { gap: 12px; }
        .cita-hora { width: 68px; padding: 12px 4px; }
        .cita-acciones { flex-wrap: wrap; }
        .cita-acciones form, .cita-acciones .btn { width: 100%; }
    }
</style>
@endpush

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow"><x-icon name="calendar" size="14" /> {{ $dia->isToday() ? 'Hoy' : ucfirst($dia->translatedFormat('l')) }}</div>
            <h1>Panel de reservas</h1>
            <div class="subtitulo">{{ ucfirst($dia->translatedFormat('l j \d\e F \d\e Y')) }} · confirma o cancela cada reserva.</div>
        </div>
        <div class="selector-fecha">
            <a href="{{ route('reservas.admin', ['fecha' => $dia->copy()->subDay()->format('Y-m-d')]) }}" class="btn btn-secondary btn-icon" aria-label="Día anterior"><x-icon name="chevron-left" /></a>
            <form method="GET" action="{{ route('reservas.admin') }}">
                <input type="date" name="fecha" value="{{ $fecha }}" onchange="this.form.submit()" aria-label="Elegir fecha">
            </form>
            <a href="{{ route('reservas.admin', ['fecha' => $dia->copy()->addDay()->format('Y-m-d')]) }}" class="btn btn-secondary btn-icon" aria-label="Día siguiente"><x-icon name="chevron-right" /></a>
        </div>
    </div>

    <form method="GET" action="{{ route('reservas.admin') }}" class="buscador" role="search">
        <x-icon name="search" size="18" />
        <input type="search" name="q" value="{{ $busqueda }}" placeholder="Buscar por número de reserva, nombre o teléfono" aria-label="Buscar reserva" maxlength="60">
        <button class="btn btn-secondary" type="submit">Buscar</button>
        @if ($busqueda !== '')<a class="btn btn-suave" href="{{ route('reservas.admin', ['fecha' => $fecha]) }}">Limpiar</a>@endif
    </form>

    @if (session('exito'))
        <div class="alerta alerta-exito" role="status"><x-icon name="check-circle" /> <div>{{ session('exito') }}</div></div>
    @endif
    @if ($errors->has('reserva'))
        <div class="alerta alerta-error" role="alert"><x-icon name="alert-circle" /> <div>{{ $errors->first('reserva') }}</div></div>
    @endif

    @unless ($esSalon || $busqueda !== '')
        @php $abrir = session('abrir_nueva') || $errors->any(); @endphp
        <details class="tarjeta nueva-reserva" style="margin-bottom:20px" @if ($abrir) open @endif>
            <summary><span class="ico-caja"><x-icon name="plus" size="18" /></span>
                <span><strong>Nueva reserva</strong><small>Para tus clientes fijos o los que te llaman: queda confirmada de una vez.</small></span>
            </summary>
            @if ($errors->any() && ! $errors->has('reserva'))
                <div class="alerta alerta-error" role="alert" style="margin:16px 0 0"><x-icon name="alert-circle" /> <div>@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div></div>
            @endif
            <form method="POST" action="{{ route('reservas.crear') }}" style="margin-top:18px">
                @csrf
                <div class="grid-2">
                    <div class="campo"><label for="nr_nombre">Nombre del cliente</label><input id="nr_nombre" name="nombre_cliente" value="{{ old('nombre_cliente') }}" maxlength="100" required></div>
                    <div class="campo"><label for="nr_tel">Teléfono</label><input id="nr_tel" name="telefono" value="{{ old('telefono') }}" inputmode="numeric" pattern="[0-9]{7,15}" maxlength="15" placeholder="3001234567" required></div>
                </div>
                <div class="grid-2">
                    <div class="campo"><label for="nr_cancha">Cancha</label>
                        <select id="nr_cancha" name="cancha_id" required>
                            @foreach ($canchasActivas as $c)<option value="{{ $c->id }}" @selected((int) old('cancha_id') === $c->id)>{{ $c->nombre }}</option>@endforeach
                        </select></div>
                    <div class="campo"><label for="nr_fecha">Fecha</label><input id="nr_fecha" type="date" name="fecha" value="{{ old('fecha', $fecha) }}" min="{{ now(config('canchas.zona', 'America/Bogota'))->toDateString() }}" required></div>
                </div>
                <div class="grid-2">
                    <div class="campo"><label for="nr_hora">Hora de inicio</label>
                        <select id="nr_hora" name="hora_inicio" required>
                            @for ($h = (int) $negocio->hora_apertura; $h < (int) $negocio->hora_cierre; $h++)
                                @php $hh = sprintf('%02d:00', $h); @endphp
                                <option value="{{ $hh }}" @selected(old('hora_inicio') === $hh)>{{ date('g:i A', strtotime($hh)) }}</option>
                            @endfor
                        </select></div>
                    <div class="campo"><label for="nr_dur">Duración</label>
                        <select id="nr_dur" name="duracion_horas" required>
                            @for ($i = 1; $i <= $negocio->max_horas_por_reserva; $i++)<option value="{{ $i }}" @selected((int) old('duracion_horas', 1) === $i)>{{ $i }} {{ $i === 1 ? 'hora' : 'horas' }}</option>@endfor
                        </select></div>
                </div>
                <div class="campo"><label for="nr_mail">Correo <span class="ayuda-inline">(opcional, para enviarle la confirmación)</span></label><input id="nr_mail" type="email" name="email_cliente" value="{{ old('email_cliente') }}" maxlength="120"></div>
                <button class="btn btn-primary" type="submit"><x-icon name="check" /> Guardar y confirmar reserva</button>
            </form>
        </details>
    @endunless

    @if ($busqueda === '')
    <div class="stats">
        <div class="stat">
            <span class="ico-caja verde"><x-icon name="calendar-days" size="20" /></span>
            <div><div class="valor">{{ $reservas->count() }}</div><div class="etiqueta">Reservas del día</div></div>
        </div>
        <div class="stat">
            <span class="ico-caja"><x-icon name="hourglass" size="20" /></span>
            <div><div class="valor">{{ $pendientes }}</div><div class="etiqueta">Pendientes</div></div>
        </div>
        <div class="stat">
            <span class="ico-caja verde"><x-icon name="check-circle" size="20" /></span>
            <div><div class="valor">{{ $confirmadas }}</div><div class="etiqueta">Confirmadas</div></div>
        </div>
    </div>
    @else
        <p class="resultado-busqueda">{{ $reservas->count() }} {{ $reservas->count() === 1 ? 'resultado' : 'resultados' }} para «{{ $busqueda }}»</p>
    @endif

    @if ($reservas->isEmpty())
        <div class="vacio">
            <div class="ico-caja"><x-icon name="inbox" size="26" /></div>
            <strong>{{ $busqueda !== '' ? 'No encontramos reservas con ese dato' : 'Sin reservas para esta fecha' }}</strong>
            {{ $busqueda !== '' ? 'Revisa el número de reserva, el nombre o el teléfono.' : 'Cuando un cliente reserve, aparecerá aquí.' }}
        </div>
    @else
        <div class="citas">
            @foreach ($reservas as $reserva)
                @php
                    $confirmada = $reserva->estado === 'confirmada';
                    $cancelada = $reserva->estado === 'cancelada';
                    $noAsistio = $reserva->no_asistio && $confirmada;
                    $inicio = \Carbon\Carbon::parse($reserva->hora_inicio);
                    $fin = \Carbon\Carbon::parse($reserva->hora_fin);
                @endphp
                <article class="cita {{ $confirmada && ! $noAsistio ? 'confirmada' : '' }} {{ $cancelada ? 'cancelada' : '' }} {{ $noAsistio ? 'no-asistio' : '' }}">
                    <div class="cita-fila">
                        <div class="cita-hora">
                            <span class="hh">{{ $inicio->format('g:i') }}</span>
                            <span class="ap">{{ $inicio->format('A') }}</span>
                            <span class="hasta">hasta<br>{{ $fin->format('g:i A') }}</span>
                        </div>
                        <div class="cita-cuerpo">
                            <span class="cita-estado">{{ $cancelada ? 'Cancelada' : ($noAsistio ? 'No asistió' : ($confirmada ? 'Confirmada' : 'Pendiente')) }}</span>
                            <div class="cita-nombre" title="{{ $reserva->nombre_cliente }}">{{ $reserva->nombre_cliente }}</div>
                            <div class="cita-servicio">{{ $esSalon ? $reserva->nombreServicios() : $reserva->cancha->nombre }}</div>
                            <div class="cita-dur">@if ($busqueda !== '')<a href="{{ route('reservas.admin', ['fecha' => $reserva->fecha->format('Y-m-d')]) }}">{{ $reserva->fecha->locale('es')->translatedFormat('D j M Y') }}</a> · @endif{{ $duracion($reserva->hora_inicio, $reserva->hora_fin) }}</div>
                            @if ($reserva->radicado)<div class="cita-radicado" title="Número de reserva">N.º {{ $reserva->radicado }}</div>@endif
                        </div>
                    </div>

                    <div class="cita-meta">
                        @if ($esSalon)
                            <span class="dato"><span class="avatar-mini">{{ $iniciales($reserva->cancha->nombre) }}</span><span>{{ $reserva->cancha->nombre }}</span></span>
                        @endif
                        <a class="dato num" href="tel:{{ $reserva->telefono }}"><span class="ico-mini"><x-icon name="phone" size="13" /></span><span>{{ $reserva->telefono }}</span></a>
                        @if ($reserva->email_cliente)
                            <a class="dato" href="mailto:{{ $reserva->email_cliente }}"><span class="ico-mini"><x-icon name="mail" size="13" /></span><span>{{ $reserva->email_cliente }}</span></a>
                        @endif
                        @if ($reserva->urlDiseno())
                            <a class="dato dato-diseno" href="{{ $reserva->urlDiseno() }}" target="_blank" rel="noopener" title="Abrir la foto del diseño"><img src="{{ $reserva->urlDiseno() }}" alt="Diseño elegido"><span>Diseño{{ $reserva->diseno_forma ? ' · ' . (\App\Models\Reserva::FORMAS_UNA[$reserva->diseno_forma] ?? '') : '' }}</span></a>
                        @endif
                    </div>

                    <div class="cita-acciones">
                        @if ($cancelada)
                            <span class="cita-ok" style="color:var(--error)"><x-icon name="x" size="18" /> Reserva cancelada</span>
                        @elseif ($noAsistio)
                            <span class="cita-ok" style="color:var(--error)"><x-icon name="x-circle" size="18" /> El cliente no asistió</span>
                        @elseif ($confirmada)
                            <span class="cita-ok"><x-icon name="check-circle" size="18" /> {{ $esSalon ? 'Cita confirmada' : ($reserva->yaEmpezo() ? 'Asistió' : 'Reserva confirmada') }}</span>
                        @else
                            <form method="POST" action="{{ route('reservas.confirmar', $reserva) }}" class="principal">
                                @csrf
                                <button type="submit" class="btn btn-success"><x-icon name="check" size="16" /> Confirmar cita</button>
                            </form>
                        @endif
                        @if (! $esSalon && ($noAsistio || ($confirmada && $reserva->yaEmpezo())))
                        <form method="POST" action="{{ route('reservas.asistencia', $reserva) }}" @unless ($noAsistio) onsubmit="return confirm('¿Marcar que {{ e($reserva->nombre_cliente) }} no asistió a esta reserva? No se contará en tus ingresos.');" @endunless>
                            @csrf
                            <button type="submit" class="btn btn-suave" title="{{ $noAsistio ? 'Quitar la marca: sí asistió' : 'El cliente no llegó a su reserva' }}"><x-icon name="{{ $noAsistio ? 'check' : 'x-circle' }}" size="16" /> {{ $noAsistio ? 'Sí asistió' : 'No asistió' }}</button>
                        </form>
                        @endif
                        @unless ($cancelada)
                        <form method="POST" action="{{ route('reservas.cancelar', $reserva) }}" onsubmit="return confirm('¿Seguro que quieres cancelar esta reserva? El horario quedará libre de nuevo.');">
                            @csrf
                            <button type="submit" class="btn btn-suave"><x-icon name="x" size="16" /> Cancelar</button>
                        </form>
                        @endunless
                    </div>
                </article>
            @endforeach
        </div>
    @endif
@endsection
