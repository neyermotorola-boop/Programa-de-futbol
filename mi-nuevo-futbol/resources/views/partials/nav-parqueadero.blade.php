{{-- Barra de navegación del panel de un parqueadero. Recibe $negocio. --}}
<style>:root { {!! $negocio->variablesMarca() !!} }</style>
<header class="topbar">
    <div class="topbar-inner">
        <a href="{{ route('parqueadero.index') }}" class="marca">
            @include('partials.logo-negocio', ['negocio' => $negocio])
            <span class="marca-texto">
                <span class="marca-nombre">{{ $negocio->name }}</span>
                <span class="marca-tag">{{ auth()->user()->esOperador() ? 'Operador · ' . auth()->user()->name : 'Parqueadero' }}</span>
            </span>
        </a>
        <nav class="menu" aria-label="Navegación principal">
            <a href="{{ route('parqueadero.index') }}" class="menu-link {{ ($activo ?? 'panel') === 'panel' ? 'activo' : '' }}">
                <x-icon name="car" /><span><b class="largo">Panel del parqueadero</b><b class="corto">Panel</b></span>
            </a>
            <a href="{{ route('parqueadero.caja') }}" class="menu-link {{ ($activo ?? '') === 'caja' ? 'activo' : '' }}">
                <x-icon name="dollar" /><span><b class="largo">Caja</b><b class="corto">Caja</b></span>
            </a>
            @unless (auth()->user()->esOperador())
            <a href="{{ route('parqueadero.historial') }}" class="menu-link {{ ($activo ?? '') === 'historial' ? 'activo' : '' }}">
                <x-icon name="receipt" /><span><b class="largo">Historial</b><b class="corto">Historial</b></span>
            </a>
            @endunless
            <a href="{{ route('clave.cambiar') }}" class="menu-link {{ ($activo ?? '') === 'clave' ? 'activo' : '' }}" title="Cambiar mi contraseña">
                <x-icon name="key" /><span><b class="largo">Contraseña</b><b class="corto">Clave</b></span>
            </a>
            <span class="menu-sep"></span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="menu-link"><x-icon name="log-out" /><span><b class="largo">Salir</b><b class="corto">Salir</b></span></button>
            </form>
        </nav>
        <div class="topbar-acciones">@include('partials.tema')</div>
    </div>
</header>
