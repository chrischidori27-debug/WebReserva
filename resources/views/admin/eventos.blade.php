@extends('layouts.principal')

@section('titulo', 'Eventos (administración)')

@section('contenido')
<div class="panel-layout">
    @include('partials.menu-admin')
    <div class="panel-principal">
        <span class="subtitulo">ADMINISTRACIÓN</span>
        <h1 class="titulo-pagina">Eventos ({{ count($eventos) }})</h1>

        @if ($errors->any())
            <div class="mensaje-error">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif
        @if ($error)
            <div class="mensaje-error">No se pudieron cargar los eventos.</div>
        @endif

        <div class="tabla-panel tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Evento</th><th>Organizador</th><th>Fecha</th><th>Vendidas</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @forelse ($eventos as $e)
                    <tr>
                        <td><a href="{{ route('eventos.detalle', $e['id']) }}"><strong>{{ $e['nombre'] }}</strong></a></td>
                        <td>{{ $e['usuarios']['nombre'] ?? '—' }}</td>
                        <td>{{ \App\Support\Formato::fechaCorta($e['fecha_inicio']) }}</td>
                        <td>{{ $e['entradas_vendidas'] }} / {{ $e['cupo'] }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.eventos.estado', $e['id']) }}" class="form-linea">
                                @csrf @method('PATCH')
                                <select name="estado" aria-label="Estado de {{ $e['nombre'] }}">
                                    @foreach (['borrador', 'publicado', 'cancelado', 'finalizado'] as $estado)
                                        <option value="{{ $estado }}" @selected($e['estado'] === $estado)>{{ ucfirst($estado) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn-contorno">Guardar</button>
                            </form>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.eventos.eliminar', $e['id']) }}" data-confirmar="¿Eliminar este evento? Si tiene reservas no se podrá eliminar.">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn-contorno btn-peligro">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="texto-suave">No hay eventos para mostrar.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
