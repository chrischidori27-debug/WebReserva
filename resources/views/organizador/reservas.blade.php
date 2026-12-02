@extends('layouts.principal')

@section('titulo', 'Reservas recibidas')

@section('contenido')
<div class="panel-layout">
    @include('partials.menu-organizador')

    <div class="panel-principal">

        <div class="panel-cabecera">
            <div>
                <span class="subtitulo">ORGANIZADOR</span>
                <h1 class="titulo-pagina">Reservas recibidas</h1>
                <p class="texto-suave">Reservas de todos tus eventos.</p>
            </div>
        </div>

        @if ($error)
            <div class="mensaje-error">No se pudieron cargar las reservas. Inténtalo nuevamente.</div>
        @endif

        <div class="tabla-panel">
            @if (count($reservas) > 0)
                <div class="tabla-contenedor">
                    <table class="tabla">
                        <thead><tr><th>Evento</th><th>Cliente</th><th>Correo</th><th>Entradas</th><th>Total</th><th>Estado</th><th>Fecha</th></tr></thead>
                        <tbody>
                        @foreach ($reservas as $r)
                            <tr>
                                <td>{{ $r['evento_nombre'] ?? '—' }}</td>
                                <td>{{ $r['cliente_nombre'] ?? '—' }}</td>
                                <td>{{ $r['cliente_email'] ?? '—' }}</td>
                                <td>{{ $r['cantidad'] }}</td>
                                <td>{{ \App\Support\Formato::bs($r['monto_total']) }}</td>
                                <td><span class="estado estado-{{ $r['estado'] }}">{{ ucfirst($r['estado']) }}</span></td>
                                <td>{{ \App\Support\Formato::fechaCorta($r['creado_en']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                @unless ($error)
                    <div class="eventos-vacios">
                        <h3>Todavía no recibiste reservas</h3>
                        <p>Cuando alguien reserve entradas para tus eventos, aparecerán aquí.</p>
                    </div>
                @endunless
            @endif
        </div>

    </div>
</div>
@endsection
