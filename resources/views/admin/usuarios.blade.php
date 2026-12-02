@extends('layouts.principal')

@section('titulo', 'Usuarios')

@section('contenido')
<div class="panel-layout">
    @include('partials.menu-admin')
    <div class="panel-principal">
        <span class="subtitulo">ADMINISTRACIÓN</span>
        <h1 class="titulo-pagina">Usuarios ({{ count($usuarios) }})</h1>

        @if ($errors->any())
            <div class="mensaje-error">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif
        @if ($error)
            <div class="mensaje-error">No se pudieron cargar los usuarios.</div>
        @endif

        <div class="tabla-panel">
            @include('admin.partials.tabla-usuarios', ['usuarios' => $usuarios, 'acciones' => true])
        </div>
        <p class="texto-suave nota-tabla">Solo se pueden eliminar cuentas sin eventos ni reservas.</p>
    </div>
</div>
@endsection
