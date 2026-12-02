@extends('layouts.principal')

@section('titulo', 'Resumen del organizador')

@section('contenido')
<div class="panel-layout">
    @include('partials.menu-organizador')

    <div class="panel-principal">

        <div class="panel-cabecera">
            <div>
                <span class="subtitulo">ORGANIZADOR</span>
                <h1 class="titulo-pagina">Resumen</h1>
            </div>
            <a href="{{ route('organizador.eventos.crear') }}" class="btn-principal">+ Crear evento</a>
        </div>

        @if ($error)
            <div class="mensaje-error">Algunos datos no se pudieron cargar. Inténtalo nuevamente.</div>
        @endif

        <div class="stats-grid stats-3">
            <div class="stat-card"><p>Eventos publicados</p><strong>{{ $estadisticas['publicados'] }}</strong></div>
            <div class="stat-card"><p>Entradas vendidas</p><strong>{{ number_format($estadisticas['vendidas']) }}</strong></div>
            <div class="stat-card"><p>Ingresos estimados</p><strong>{{ \App\Support\Formato::bs($estadisticas['ingresos']) }}</strong></div>
        </div>

        <div class="dos-columnas">

            <div class="tabla-panel">
                <div class="tabla-panel-cabecera"><h2>Próximos eventos</h2>
                    <a href="{{ route('organizador.eventos') }}" class="btn-contorno">Ver todos</a>
                </div>
                @forelse ($proximos as $evento)
                    <div class="lista-fila">
                        <div>
                            <a href="{{ route('eventos.detalle', $evento['id']) }}"><strong>{{ $evento['nombre'] }}</strong></a>
                            <p class="texto-suave">{{ \App\Support\Formato::fechaHora($evento['fecha_inicio']) }}</p>
                        </div>
                        <span class="texto-suave">{{ $evento['entradas_vendidas'] }} / {{ $evento['cupo'] }}</span>
                    </div>
                @empty
                    <p class="texto-suave lista-vacia">No tienes eventos publicados próximos.</p>
                @endforelse
            </div>

            <div class="tabla-panel">
                <div class="tabla-panel-cabecera"><h2>Últimas reservas</h2>
                    <a href="{{ route('organizador.reservas') }}" class="btn-contorno">Ver todas</a>
                </div>
                @forelse ($reservas as $reserva)
                    <div class="lista-fila">
                        <div>
                            <strong>{{ $reserva['cliente_nombre'] ?? '—' }}</strong>
                            <p class="texto-suave">{{ $reserva['evento_nombre'] ?? '' }} &middot; {{ $reserva['cantidad'] }} {{ (int) $reserva['cantidad'] === 1 ? 'entrada' : 'entradas' }}</p>
                        </div>
                        <span class="estado estado-{{ $reserva['estado'] }}">{{ ucfirst($reserva['estado']) }}</span>
                    </div>
                @empty
                    <p class="texto-suave lista-vacia">Todavía no recibiste reservas.</p>
                @endforelse
            </div>

        </div>

    </div>
</div>
@endsection
