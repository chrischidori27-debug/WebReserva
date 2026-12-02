@extends('layouts.principal')

@section('titulo', 'Reservas (administración)')

@section('contenido')
<div class="panel-layout">
    @include('partials.menu-admin')
    <div class="panel-principal">
        <span class="subtitulo">ADMINISTRACIÓN</span>
        <h1 class="titulo-pagina">Reservas ({{ count($reservas) }})</h1>

        @if ($errors->any())
            <div class="mensaje-error">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif
        @if ($error)
            <div class="mensaje-error">No se pudieron cargar las reservas. Verifica que ejecutaste supabase/reservas_pagos_paneles.sql.</div>
        @endif

        <div class="tabla-panel tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Evento</th><th>Cliente</th><th>Cant.</th><th>Total</th><th>Estado</th><th>Pago</th><th>Fecha</th><th></th></tr></thead>
                <tbody>
                @forelse ($reservas as $r)
                    <tr>
                        <td>{{ $r['evento_nombre'] ?? '—' }}</td>
                        <td>{{ $r['cliente_nombre'] ?? '—' }}<p class="texto-suave">{{ $r['cliente_email'] ?? '' }}</p></td>
                        <td>{{ $r['cantidad'] }}</td>
                        <td>{{ \App\Support\Formato::bs($r['monto_total']) }}</td>
                        <td><span class="estado estado-{{ $r['estado'] }}">{{ ucfirst($r['estado']) }}</span></td>
                        <td>
                            @if (!empty($r['pago_estado']))
                                <span class="estado estado-{{ $r['pago_estado'] }}">{{ ucfirst($r['pago_estado']) }}</span>
                                <p class="texto-suave">{{ ucfirst($r['pago_metodo'] ?? '') }}</p>
                            @else
                                <span class="texto-suave">Sin pago</span>
                            @endif
                        </td>
                        <td>{{ \App\Support\Formato::fechaCorta($r['creado_en']) }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.reservas.eliminar', $r['reserva_id']) }}" data-confirmar="¿Eliminar esta reserva y su pago? Se devolverán las entradas al cupo.">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn-contorno btn-peligro">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="texto-suave">No hay reservas para mostrar.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
