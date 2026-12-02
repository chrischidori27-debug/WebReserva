@extends('layouts.principal')

@section('titulo', 'Eventos')

@section('contenido')
@php
    $hayFiltros = collect($filtros)->except(['pagina', 'orden'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
@endphp
<section class="seccion contenedor">

    <span class="subtitulo">EVENTOS</span>
    <h1 class="titulo-pagina">Todos los eventos</h1>
    <p class="texto-suave subtitulo-pagina">Encuentra conciertos, conferencias, talleres y mucho más.</p>

    <form class="buscador buscador-listado" method="GET" action="{{ route('eventos.listado') }}">

        <div class="buscador-campo buscador-campo-ancho">
            <label for="q">¿Qué estás buscando?</label>
            <input type="text" id="q" name="q" value="{{ $filtros['q'] ?? '' }}" maxlength="100" placeholder="Nombre del evento...">
        </div>

        <div class="buscador-campo">
            <label for="tipo">Categoría</label>
            <select id="tipo" name="tipo">
                <option value="">Todas las categorías</option>
                @foreach ($categorias as $categoria)
                    <option value="{{ $categoria['id'] }}" @selected(($filtros['tipo'] ?? '') == $categoria['id'])>{{ $categoria['nombre'] }}</option>
                @endforeach
            </select>
        </div>

        <div class="buscador-campo">
            <label for="fecha">Fecha</label>
            <select id="fecha" name="fecha">
                @foreach (['' => 'Cualquier fecha', 'hoy' => 'Hoy', 'semana' => 'Próximos 7 días', 'mes' => 'Este mes', 'proximo_mes' => 'Próximo mes'] as $valor => $texto)
                    <option value="{{ $valor }}" @selected(($filtros['fecha'] ?? '') === $valor)>{{ $texto }}</option>
                @endforeach
            </select>
        </div>

        <div class="buscador-campo">
            <label for="precio">Precio máximo</label>
            <select id="precio" name="precio">
                @foreach (['' => 'Sin límite', '0' => 'Gratis', '50' => 'Hasta Bs 50', '100' => 'Hasta Bs 100', '200' => 'Hasta Bs 200', '500' => 'Hasta Bs 500'] as $valor => $texto)
                    <option value="{{ $valor }}" @selected((string) ($filtros['precio'] ?? '') === (string) $valor)>{{ $texto }}</option>
                @endforeach
            </select>
        </div>

        <input type="hidden" name="orden" value="{{ $filtros['orden'] ?? 'proximos' }}">
        <button type="submit" class="btn-buscar">Buscar eventos</button>
    </form>

    @if ($errorServicio)
        <div class="mensaje-error">No se pudieron cargar los eventos en este momento. Inténtalo nuevamente.</div>
    @endif

    <div class="listado-encabezado">
        <h2>{{ $total }} {{ $total === 1 ? 'evento encontrado' : 'eventos encontrados' }}</h2>

        <form method="GET" action="{{ route('eventos.listado') }}" class="orden-form">
            @foreach (['q', 'tipo', 'fecha', 'precio'] as $campo)
                @if (($filtros[$campo] ?? '') !== '')
                    <input type="hidden" name="{{ $campo }}" value="{{ $filtros[$campo] }}">
                @endif
            @endforeach
            <label for="orden" class="sr-only">Ordenar por</label>
            <select id="orden" name="orden" data-enviar-al-cambiar>
                @foreach (['proximos' => 'Ordenar: Más próximos', 'precio_asc' => 'Ordenar: Menor precio', 'precio_desc' => 'Ordenar: Mayor precio', 'recientes' => 'Ordenar: Recién publicados'] as $valor => $texto)
                    <option value="{{ $valor }}" @selected(($filtros['orden'] ?? 'proximos') === $valor)>{{ $texto }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn-contorno">Ordenar</button></noscript>
        </form>
    </div>

    <div class="eventos-grid">
        @forelse ($eventos as $evento)
            @include('partials.evento-tarjeta', ['evento' => $evento])
        @empty
            <div class="eventos-vacios">
                @if ($hayFiltros)
                    <h3>No encontramos eventos con esos filtros</h3>
                    <p><a href="{{ route('eventos.listado') }}">Quitar filtros</a></p>
                @else
                    <h3>Próximamente tendremos eventos</h3>
                    <p>Estamos preparando nuevas experiencias para ti.</p>
                @endif
            </div>
        @endforelse
    </div>

    @include('partials.paginacion', ['pagina' => $pagina, 'totalPaginas' => $totalPaginas])

</section>
@endsection
