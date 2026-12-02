@extends('layouts.principal')

@section('titulo', 'Administración')

@section('contenido')
@php
    $colores = ['reserva' => 'punto-verde', 'usuario' => 'punto-violeta', 'evento' => 'punto-amarillo'];
@endphp
<div class="panel-layout">
    @include('partials.menu-admin')

    <div class="panel-principal">

        <span class="subtitulo">ADMINISTRACIÓN</span>
        <h1 class="titulo-pagina">Resumen de la plataforma</h1>

        @if ($errors->any())
            <div class="mensaje-error">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif
        @if ($error)
            <div class="mensaje-error">Algunos datos no se pudieron cargar. Verifica que ejecutaste el script supabase/reservas_pagos_paneles.sql.</div>
        @endif

        <div class="stats-grid">
            <div class="stat-card"><p>Usuarios registrados</p><strong>{{ number_format($resumen['usuarios'] ?? 0) }}</strong></div>
            <div class="stat-card"><p>Eventos publicados</p><strong>{{ number_format($resumen['eventos_publicados'] ?? 0) }}</strong></div>
            <div class="stat-card"><p>Reservas</p><strong>{{ number_format($resumen['reservas'] ?? 0) }}</strong></div>
            <div class="stat-card"><p>Pagos simulados</p><strong>{{ \App\Support\Formato::bs($resumen['pagos_total'] ?? 0) }}</strong></div>
        </div>

        <div class="dos-columnas dos-columnas-desigual">

            <div class="tarjeta-panel">
                <h2>Reservas por día</h2>
                <p class="texto-suave">Última semana</p>
                <div class="grafico-barras" role="img" aria-label="Reservas por día de la última semana">
                    @foreach ($barras as $barra)
                        <div class="barra-columna">
                            <span class="barra-valor">{{ $barra['total'] }}</span>
                            <div class="barra" style="height: {{ $barra['altura'] }}%"></div>
                            <span class="barra-etiqueta">{{ $barra['etiqueta'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="tarjeta-panel">
                <h2>Actividad reciente</h2>
                @forelse ($actividad as $item)
                    <div class="actividad-fila">
                        <span class="punto {{ $colores[$item['tipo']] ?? 'punto-violeta' }}" aria-hidden="true"></span>
                        <span class="actividad-texto">{{ $item['texto'] }}</span>
                        <span class="texto-suave actividad-hora">{{ \App\Support\Formato::hace($item['fecha']) }}</span>
                    </div>
                @empty
                    <p class="texto-suave lista-vacia">Todavía no hay actividad.</p>
                @endforelse
            </div>

        </div>

        <div class="tabla-panel">
            <div class="tabla-panel-cabecera">
                <h2>Usuarios</h2>
                <a href="{{ route('admin.usuarios') }}" class="btn-contorno">Ver todos</a>
            </div>
            @include('admin.partials.tabla-usuarios', ['usuarios' => $usuarios])
        </div>

    </div>
</div>
@endsection
