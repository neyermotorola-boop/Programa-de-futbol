@extends('layouts.app')

@section('title', 'Cancelar reserva — ' . $negocio->name)

@section('header')
<style>:root { {!! $negocio->variablesMarca() !!} }</style>
<header class="topbar">
    <div class="topbar-inner">
        <span class="marca">
            @include('partials.logo-negocio', ['negocio' => $negocio])
            <span class="marca-texto">
                <span class="marca-nombre">{{ $negocio->name }}</span>
                <span class="marca-tag">{{ $negocio->eslogan ?: 'Reservas en línea' }}</span>
            </span>
        </span>
        <div class="topbar-acciones">@include('partials.tema')</div>
    </div>
</header>
@endsection

@section('content')
    <div class="vacio" style="max-width: 560px; margin: clamp(30px, 8vw, 90px) auto;">
        @if ($resultado === 'cancelada')
            <div class="ico-caja"><x-icon name="check-circle" size="26" /></div>
            <strong>Tu reserva quedó cancelada</strong>
            El horario quedó libre. Si quieres, puedes hacer una nueva reserva cuando lo necesites.
            <br><a href="{{ route('reservas.index', $negocio->slug) }}" class="btn btn-primary" style="margin-top:18px">Hacer una nueva reserva</a>
        @elseif ($resultado === 'ya_cancelada')
            <div class="ico-caja"><x-icon name="check-circle" size="26" /></div>
            <strong>Esta reserva ya estaba cancelada</strong>
            No tienes que hacer nada más.
        @elseif ($resultado === 'ya_empezo')
            <div class="ico-caja"><x-icon name="alert-circle" size="26" /></div>
            <strong>Ya no se puede cancelar en línea</strong>
            La hora de la reserva ya empezó.
            @if ($negocio->telefono_contacto)<br>Comunícate con {{ $negocio->name }} al <b>{{ $negocio->telefono_contacto }}</b>.@endif
        @else
            <div class="ico-caja"><x-icon name="calendar" size="26" /></div>
            <strong>¿Quieres cancelar tu reserva?</strong>
            <div style="margin:14px 0; text-align:left; display:inline-block">
                <div><b>{{ $reserva->nombre_cliente }}</b>@if ($reserva->radicado) · N.º {{ $reserva->radicado }}@endif</div>
                <div>{{ $esSalon ? $reserva->nombreServicios() : $reserva->cancha->nombre }}</div>
                <div>{{ ucfirst($reserva->fecha->locale('es')->translatedFormat('l j \d\e F \d\e Y')) }}</div>
                <div>{{ date('g:i A', strtotime($reserva->hora_inicio)) }} – {{ date('g:i A', strtotime($reserva->hora_fin)) }}</div>
            </div>
            <form method="POST" action="{{ request()->fullUrl() }}">
                @csrf
                <button type="submit" class="btn btn-primary"><x-icon name="x" size="16" /> Sí, cancelar mi reserva</button>
            </form>
        @endif
    </div>
@endsection
