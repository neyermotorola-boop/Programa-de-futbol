@extends('layouts.app')

@section('title', 'Colores del panel')

@section('nav')
    @include('partials.nav-superadmin', ['activo' => 'colores'])
@endsection

@push('styles')
<style>
    .colores-marca { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .colores-marca label { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 14px; background: var(--superficie-alta); border: 1px solid var(--borde); cursor: pointer; font-size: 14px; }
    .colores-marca input[type=color] { flex: none; width: 52px; height: 46px; padding: 3px; border-radius: 10px; border: 1px solid var(--borde-fuerte); background: transparent; cursor: pointer; }
    .colores-marca code { display: block; color: var(--muted); font-size: 12px; margin-top: 2px; }
    .paletas-sa { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 16px; font-size: 13px; color: var(--muted); }
    .paletas-sa button { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px 6px 8px; border-radius: 999px; background: var(--superficie-alta); border: 1px solid var(--borde); color: var(--linea); font: inherit; font-size: 13px; cursor: pointer; }
    .paletas-sa button:hover { border-color: var(--borde-fuerte); }
    .paletas-sa i { width: 18px; height: 18px; border-radius: 50%; display: block; }
    .colores-acciones { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 18px; }
    @media (max-width: 560px) { .colores-marca { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
    @php
        $paletas = [['Estadio', '#2F6B3C', '#F2A93B'], ['Océano', '#1E4E8C', '#FF8A3D'], ['Élite', '#1F1F24', '#D4AF37'], ['Rosa', '#8E3B5F', '#F4B6C2'], ['Lavanda', '#4B3B8F', '#7FE0C2'], ['Coral', '#0F5257', '#FF6F59']];
        $primario = old('color_primario', $admin->color_primario ?: $admin->coloresPorDefecto()[0]);
        $acento = old('color_acento', $admin->color_acento ?: $admin->coloresPorDefecto()[1]);
    @endphp

    <a href="{{ route('superadmin.index') }}" class="enlace-volver"><x-icon name="arrow-left" size="16" /> Volver a negocios</a>
    <div class="page-head">
        <div>
            <h1>Colores del panel</h1>
            <p class="sub">Elige los colores de tu panel de super admin. Los negocios no se ven afectados: cada uno elige los suyos en su Configuración.</p>
        </div>
    </div>

    @if (session('exito'))
        <div class="alerta alerta-exito" role="status"><x-icon name="check-circle" /> <div>{{ session('exito') }}</div></div>
    @endif
    @if ($errors->any())
        <div class="alerta alerta-error" role="alert"><x-icon name="alert-circle" /> <div>@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div></div>
    @endif

    <form method="POST" action="{{ route('superadmin.colores.guardar') }}" class="tarjeta">
        @csrf
        <div class="tarjeta-titulo">
            <span class="ico-caja"><x-icon name="sparkles" /></span>
            <h2>Colores de tu marca <small>Mueve el selector y mira cómo cambia la pantalla al instante</small></h2>
        </div>

        <div class="colores-marca">
            <label>
                <input type="color" name="color_primario" id="colorPrimario" value="{{ $primario }}">
                <span><b>Principal</b><code id="codPrimario">{{ strtoupper($primario) }}</code></span>
            </label>
            <label>
                <input type="color" name="color_acento" id="colorAcento" value="{{ $acento }}">
                <span><b>Acento (botones)</b><code id="codAcento">{{ strtoupper($acento) }}</code></span>
            </label>
        </div>

        <div class="paletas-sa">
            <span>Combinaciones:</span>
            @foreach ($paletas as [$nombre, $p, $a])
                <button type="button" data-primario="{{ $p }}" data-acento="{{ $a }}"><i style="background:linear-gradient(135deg, {{ $p }} 50%, {{ $a }} 50%)"></i> {{ $nombre }}</button>
            @endforeach
        </div>

        <div class="colores-acciones">
            <button type="submit" class="btn btn-primary"><x-icon name="check" /> Guardar colores</button>
            <button type="submit" name="restablecer" value="1" class="btn btn-suave" formnovalidate onclick="return confirm('¿Volver a los colores originales?');"><x-icon name="x" /> Restablecer</button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
    (function () {
        const p = document.getElementById('colorPrimario'), a = document.getElementById('colorAcento');
        const raiz = document.documentElement.style;
        function ver() {
            // Vista previa inmediata; al guardar, el servidor calcula además los tonos con buen contraste
            raiz.setProperty('--turf', p.value);
            raiz.setProperty('--floodlight', a.value);
            document.getElementById('codPrimario').textContent = p.value.toUpperCase();
            document.getElementById('codAcento').textContent = a.value.toUpperCase();
        }
        [p, a].forEach(i => i.addEventListener('input', ver));
        document.querySelectorAll('.paletas-sa button').forEach(b => b.addEventListener('click', () => {
            p.value = b.dataset.primario; a.value = b.dataset.acento; ver();
        }));
    })();
</script>
@endpush
