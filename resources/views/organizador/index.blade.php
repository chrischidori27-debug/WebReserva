@extends('layouts.principal')

@section('titulo', 'Mis eventos')

@section('contenido')
<div class="panel-layout">
    @include('partials.menu-organizador')

    <div class="panel-principal">

        <div class="panel-cabecera">
            <div>
                <span class="subtitulo">ORGANIZADOR</span>
                <h1 class="titulo-pagina">Mis eventos</h1>
            </div>
            <a href="{{ route('organizador.eventos.crear') }}" class="btn-principal">+ Crear evento</a>
        </div>

        @if ($errors->any())
            <div class="mensaje-error">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif
        @if ($error)
            <div class="mensaje-error">No se pudieron cargar tus eventos. Inténtalo nuevamente.</div>
        @endif

        <div class="stats-grid stats-3">
            <div class="stat-card"><p>Eventos publicados</p><strong>{{ $estadisticas['publicados'] }}</strong></div>
            <div class="stat-card"><p>Entradas vendidas</p><strong>{{ number_format($estadisticas['vendidas']) }}</strong></div>
            <div class="stat-card"><p>Ingresos estimados</p><strong>{{ \App\Support\Formato::bs($estadisticas['ingresos']) }}</strong></div>
        </div>

        <div class="tabla-panel">
            <div class="tabla-panel-cabecera">
                <h2>Listado de eventos</h2>
                <form method="GET" action="{{ route('organizador.eventos') }}" class="busqueda-tabla">
                    <label for="buscar" class="sr-only">Buscar evento</label>
                    <input type="search" id="buscar" name="q" value="{{ $busqueda }}" maxlength="100" placeholder="Buscar evento...">
                </form>
            </div>

            @if (count($eventos) > 0)
                <div class="tabla-contenedor">
                    <table class="tabla">
                        <thead>
                            <tr><th>Evento</th><th>Fecha</th><th>Precio</th><th>Vendidas / Cupo</th><th>Estado</th><th>Acciones</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($eventos as $evento)
                            @php
                                $imagen = \App\Support\ImagenCategoria::paraEvento($evento);
                                $pct = (int) $evento['cupo'] > 0 ? min(100, (int) round(((int) $evento['entradas_vendidas'] / (int) $evento['cupo']) * 100)) : 0;
                            @endphp
                            <tr>
                                <td>
                                    <div class="celda-evento">
                                        <span class="evento-imagen imagen-musica miniatura-tabla{{ $imagen ? ' evento-imagen-foto' : '' }}"
                                              @if ($imagen) style="--imagen: url('{{ $imagen }}')" @endif></span>
                                        <div>
                                            <a href="{{ route('eventos.detalle', $evento['id']) }}"><strong>{{ $evento['nombre'] }}</strong></a>
                                            <p class="texto-suave">{{ $evento['tipos_evento']['nombre'] ?? 'Sin categoría' }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td>{{ \App\Support\Formato::fechaCorta($evento['fecha_inicio']) }}</td>
                                <td>{{ (float) $evento['precio'] > 0 ? 'Bs ' . rtrim(rtrim(number_format((float) $evento['precio'], 2), '0'), '.') : 'Gratis' }}</td>
                                <td>
                                    <span class="vendidas-texto">{{ $evento['entradas_vendidas'] }} / {{ $evento['cupo'] }}</span>
                                    <div class="progreso progreso-chico"><span style="width: {{ $pct }}%"></span></div>
                                </td>
                                <td><span class="estado estado-{{ $evento['estado'] }}">{{ ucfirst($evento['estado']) }}</span></td>
                                <td>
                                    <div class="acciones-fila">
                                        <a href="{{ route('organizador.eventos.editar', $evento['id']) }}" class="btn-contorno">Editar</a>
                                        <a href="{{ route('organizador.eventos.asistentes', $evento['id']) }}" class="btn-contorno">Asistentes</a>
                                        @if (in_array($evento['estado'], ['borrador', 'cancelado'], true))
                                            <form method="POST" action="{{ route('organizador.eventos.estado', $evento['id']) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="estado" value="publicado">
                                                <button class="btn-relleno" type="submit">Publicar</button>
                                            </form>
                                        @elseif ($evento['estado'] === 'publicado')
                                            <form method="POST" action="{{ route('organizador.eventos.estado', $evento['id']) }}" data-confirmar="¿Cancelar este evento?">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="estado" value="cancelado">
                                                <button class="btn-contorno btn-peligro" type="submit">Cancelar</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                @unless ($error)
                    <div class="eventos-vacios">
                        @if ($busqueda !== '')
                            <h3>No hay eventos que coincidan con "{{ $busqueda }}"</h3>
                            <p><a href="{{ route('organizador.eventos') }}">Quitar búsqueda</a></p>
                        @else
                            <h3>Todavía no has creado eventos</h3>
                            <p>Crea tu primer evento para empezar a vender entradas.</p>
                        @endif
                    </div>
                @endunless
            @endif
        </div>

    </div>
</div>
@endsection
