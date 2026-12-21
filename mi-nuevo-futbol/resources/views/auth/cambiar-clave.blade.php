@extends('layouts.app')

@section('title', 'Cambiar contraseña')

@section('nav')
    @if ($obligatorio)
        {{-- Primer ingreso: solo la marca y "Salir", sin acceso al resto del sistema hasta cambiarla --}}
        <style>:root { {!! $negocio?->variablesMarca() ?? $usuario->variablesMarca() !!} }</style>
        <header class="topbar">
            <div class="topbar-inner">
                <span class="marca">
                    @if ($negocio) @include('partials.logo-negocio', ['negocio' => $negocio]) @endif
                    <span class="marca-texto"><span class="marca-nombre">{{ $negocio?->name ?? 'CanchaYa' }}</span><span class="marca-tag">Tu primer ingreso</span></span>
                </span>
                <nav class="menu">
                    <form method="POST" action="{{ route('logout') }}">@csrf
                        <button type="submit" class="menu-link"><x-icon name="log-out" /><span><b class="largo">Salir</b><b class="corto">Salir</b></span></button>
                    </form>
                </nav>
                <div class="topbar-acciones">@include('partials.tema')</div>
            </div>
        </header>
    @elseif ($usuario->es_superadmin)
        @include('partials.nav-superadmin', ['activo' => 'clave'])
    @elseif ($usuario->esParqueadero())
        @include('partials.nav-parqueadero', ['negocio' => $negocio, 'activo' => 'clave'])
    @else
        @include('partials.nav-negocio', ['negocio' => $negocio, 'activo' => 'clave'])
    @endif
@endsection

@section('content')
    <div style="max-width: 520px; margin: 0 auto;">
        <div class="page-head">
            <div>
                <h1>{{ $obligatorio ? 'Crea tu contraseña' : 'Cambiar contraseña' }}</h1>
                <p class="sub">
                    @if ($obligatorio)
                        Entraste con una contraseña temporal. Crea una propia para continuar: <b>solo tú la sabrás</b>, ni siquiera quien te creó la cuenta.
                    @else
                        Escribe tu contraseña actual y elige una nueva.
                    @endif
                </p>
            </div>
        </div>

        @if ($errors->any())
            <div class="alerta alerta-error" role="alert"><x-icon name="alert-circle" /> <div>@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div></div>
        @endif

        <form method="POST" action="{{ route('clave.actualizar') }}" class="tarjeta">
            @csrf
            <div class="campo">
                <label for="actual">{{ $obligatorio ? 'Contraseña temporal (la que te entregaron)' : 'Contraseña actual' }}</label>
                <div class="control"><x-icon name="lock" /><input type="password" id="actual" name="actual" autocomplete="current-password" required autofocus></div>
            </div>
            <div class="campo">
                <label for="nueva">Contraseña nueva</label>
                <div class="control"><x-icon name="key" /><input type="password" id="nueva" name="nueva" minlength="8" autocomplete="new-password" required></div>
                <div class="ayuda">Mínimo 8 caracteres.</div>
            </div>
            <div class="campo">
                <label for="nueva_confirmation">Repite la contraseña nueva</label>
                <div class="control"><x-icon name="key" /><input type="password" id="nueva_confirmation" name="nueva_confirmation" minlength="8" autocomplete="new-password" required></div>
            </div>
            <button type="submit" class="btn btn-primary btn-block"><x-icon name="check" /> {{ $obligatorio ? 'Guardar y continuar' : 'Cambiar contraseña' }}</button>
        </form>
    </div>
@endsection
