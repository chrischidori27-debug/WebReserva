@extends('layouts.principal')

@section('titulo', 'Asistentes')

@section('contenido')
@php
    $totalEntradas = collect($asistentes)->sum(fn ($a) => (int) ($a['cantidad'] ?? 0));
@endphp
<div class="panel-layout">
@include('partials.menu-organizador')
<div class="panel-principal">
    <a href="{{ route('organizador.eventos') }}" class="enlace-volver">&larr; Volver a mis eventos</a>

    <div class="seccion-titulo">
        <div>
            <span class="subtitulo">ASISTENTES</span>
            <h2>{{ $evento['nombre'] }}</h2>
            <p class="texto-suave">
                {{ count($asistentes) }} {{ count($asistentes) === 1 ? 'reserva' : 'reservas' }}
                &middot; {{ $totalEntradas }} {{ $totalEntradas === 1 ? 'entrada' : 'entradas' }}
                &middot; Cupo: {{ $evento['entradas_vendidas'] }} / {{ $evento['cupo'] }}
            </p>
        </div>
    </div>

    @if ($error)
        <div class="mensaje-error">No se pudieron cargar los asistentes. Inténtalo nuevamente.</div>
    @endif

    @if (count($asistentes) > 0)
        <div class="tabla-contenedor">
            <table class="tabla">
                <thead>
                    <tr><th>Nombre</th><th>Correo</th><th>Entradas</th><th>Total</th><th>Estado</th><th>Fecha</th></tr>
                </thead>
                <tbody>
                @foreach ($asistentes as $asistente)
                    <tr>
                        <td>{{ $asistente['nombre'] ?? '—' }}</td>
                        <td>{{ $asistente['email'] ?? '—' }}</td>
                        <td>{{ $asistente['cantidad'] }}</td>
                        <td>Bs {{ number_format((float) ($asistente['monto_total'] ?? 0), 2) }}</td>
                        <td><span class="estado estado-{{ $asistente['estado'] ?? '' }}">{{ ucfirst($asistente['estado'] ?? '') }}</span></td>
                        <td>{{ !empty($asistente['creado_en']) ? \Carbon\Carbon::parse($asistente['creado_en'])->format('d/m/Y H:i') : '' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        @unless ($error)
            <div class="eventos-vacios">
                <h3>Todavía no hay asistentes</h3>
                <p>Cuando alguien reserve entradas para este evento, aparecerá aquí.</p>
            </div>
        @endunless
    @endif
</div>
</div>
@endsection
