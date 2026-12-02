@extends('layouts.principal')

@section('titulo', 'Pagos (administración)')

@section('contenido')
<div class="panel-layout">
    @include('partials.menu-admin')
    <div class="panel-principal">
        <span class="subtitulo">ADMINISTRACIÓN</span>
        <h1 class="titulo-pagina">Pagos simulados ({{ count($pagos) }})</h1>

        @if ($errors->any())
            <div class="mensaje-error">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif
        @if ($error)
            <div class="mensaje-error">No se pudieron cargar los pagos. Verifica que ejecutaste supabase/reservas_pagos_paneles.sql.</div>
        @endif

        <div class="tabla-panel tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Evento</th><th>Cliente</th><th>Monto</th><th>Método</th><th>Referencia</th><th>Fecha</th><th>Estado</th></tr></thead>
                <tbody>
                @forelse ($pagos as $p)
                    <tr>
                        <td>{{ $p['evento_nombre'] ?? '—' }}</td>
                        <td>{{ $p['cliente_nombre'] ?? '—' }}</td>
                        <td>{{ \App\Support\Formato::bs($p['monto']) }}</td>
                        <td>{{ ucfirst($p['metodo'] ?? '') }}</td>
                        <td>{{ $p['referencia'] ?? '—' }}</td>
                        <td>{{ \App\Support\Formato::fechaCorta($p['pagado_en'] ?? null) }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.pagos.estado', $p['pago_id']) }}" class="form-linea">
                                @csrf @method('PATCH')
                                <select name="estado" aria-label="Estado del pago">
                                    @foreach (['pendiente', 'pagado', 'fallido', 'reembolsado'] as $estado)
                                        <option value="{{ $estado }}" @selected(($p['estado'] ?? '') === $estado)>{{ ucfirst($estado) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn-contorno">Guardar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="texto-suave">No hay pagos para mostrar.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
