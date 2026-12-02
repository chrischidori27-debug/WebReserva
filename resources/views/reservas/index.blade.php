@extends('layouts.principal')

@section('titulo', 'Mis reservas')

@section('contenido')
<section class="seccion contenedor">

    <span class="subtitulo">MI CUENTA</span>
    <h1 class="titulo-pagina">Mis reservas</h1>
    <p class="texto-suave subtitulo-pagina">Consulta, paga o cancela las reservas que realizaste.</p>

    @if ($errors->any())
        <div class="mensaje-error">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif
    @if ($error)
        <div class="mensaje-error">No se pudieron cargar tus reservas. Inténtalo nuevamente.</div>
    @endif

    <nav class="pestanas" aria-label="Filtrar reservas por estado">
        @foreach ([[null, 'Todas', 'todas'], ['pendiente', 'Pendientes', 'pendiente'], ['confirmada', 'Confirmadas', 'confirmada'], ['cancelada', 'Canceladas', 'cancelada']] as [$clave, $texto, $indice])
            <a href="{{ $clave ? route('reservas.index', ['estado' => $clave]) : route('reservas.index') }}"
               @class(['pestana', 'activa' => $estado === $clave])>{{ $texto }} ({{ $conteo[$indice] ?? 0 }})</a>
        @endforeach
    </nav>

    @if (count($reservas) > 0)
        <div class="tabla-panel tabla-contenedor">
            <table class="tabla tabla-reservas">
                <thead>
                    <tr><th>Evento</th><th>Fecha del evento</th><th>Cant.</th><th>Monto total</th><th>Estado</th><th>Acciones</th></tr>
                </thead>
                <tbody>
                @foreach ($reservas as $reserva)
                    @php
                        $evento = $reserva['eventos'] ?? null;
                        $imagen = $evento ? \App\Support\ImagenCategoria::paraEvento($evento) : null;
                        $puedeCancelar = $reserva['estado'] === 'pendiente'
                            || ($reserva['estado'] === 'confirmada' && $evento && \Carbon\Carbon::parse($evento['fecha_inicio'])->isFuture());
                    @endphp
                    <tr>
                        <td>
                            <div class="celda-evento">
                                <span class="evento-imagen imagen-musica miniatura-tabla{{ $imagen ? ' evento-imagen-foto' : '' }}"
                                      @if ($imagen) style="--imagen: url('{{ $imagen }}')" @endif></span>
                                <div>
                                    <strong>{{ $evento['nombre'] ?? 'Evento no disponible' }}</strong>
                                    <p class="texto-suave">Reserva</p>
                                </div>
                            </div>
                        </td>
                        <td>{{ $evento ? \App\Support\Formato::fecha($evento['fecha_inicio']) : '—' }}</td>
                        <td>{{ $reserva['cantidad'] }}</td>
                        <td><strong>{{ \App\Support\Formato::bs($reserva['monto_total']) }}</strong></td>
                        <td><span class="estado estado-{{ $reserva['estado'] }}">{{ ucfirst($reserva['estado']) }}</span></td>
                        <td>
                            <div class="acciones-fila">
                                @if ($reserva['estado'] === 'pendiente')
                                    <a href="{{ route('reservas.mostrar', $reserva['id']) }}" class="btn-relleno">Pagar</a>
                                @else
                                    <a href="{{ route('reservas.mostrar', $reserva['id']) }}" class="btn-contorno">Ver detalle</a>
                                @endif

                                @if ($puedeCancelar)
                                    <form method="POST" action="{{ route('reservas.cancelar', $reserva['id']) }}" data-confirmar="¿Cancelar esta reserva? Las entradas volverán a estar disponibles.">
                                        @csrf
                                        <button type="submit" class="btn-contorno btn-peligro">Cancelar</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="tabla-pie">
            <p class="texto-suave">Mostrando {{ count($reservas) }} de {{ $total }} {{ $total === 1 ? 'reserva' : 'reservas' }}</p>
            @include('partials.paginacion', ['pagina' => $pagina, 'totalPaginas' => $totalPaginas])
        </div>
    @else
        @unless ($error)
            <div class="eventos-vacios">
                @if ($estado)
                    <h3>No tienes reservas en este estado</h3>
                    <p><a href="{{ route('reservas.index') }}">Ver todas mis reservas</a></p>
                @else
                    <h3>Aún no tienes reservas</h3>
                    <p><a href="{{ route('eventos.listado') }}">Explora los eventos disponibles</a></p>
                @endif
            </div>
        @endunless
    @endif
</section>
@endsection
