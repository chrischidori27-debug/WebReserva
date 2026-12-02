
@extends('layouts.principal')

@section('titulo', 'Inicio')

@section('contenido')

    <!-- SECCION PRINCIPAL -->

    <section class="hero">

        <div class="contenedor hero-contenido">

            <div class="hero-texto">

                <span class="etiqueta">
                    TU PROXIMA EXPERIENCIA COMIENZA AQUI
                </span>

                <h1>
                    Descubre eventos.
                    <span>Vive momentos.</span>
                </h1>

                <p>
                    Encuentra conciertos, conferencias, festivales
                    y experiencias únicas. Todo en un solo lugar.
                </p>

                <a href="#eventos" class="btn-principal">
                    Explorar eventos
                    <span class="flecha">→</span>
                </a>

            </div>

        </div>

    </section>


    <!-- BUSCADOR -->

    <section class="buscador-seccion">

        <div class="contenedor">

            <form class="buscador" method="GET" action="{{ route('inicio') }}#eventos">

                <div class="buscador-campo">

                    <label for="buscarEvento">
                        ¿Qué estás buscando?
                    </label>

                    <input
                        type="text"
                        id="buscarEvento"
                        name="q"
                        value="{{ $filtros['q'] ?? '' }}"
                        maxlength="100"
                        placeholder="Nombre del evento..."
                    >

                </div>

                <div class="buscador-campo">

                    <label for="categoriaEvento">
                        Categoría
                    </label>

                    <select id="categoriaEvento" name="tipo">

                        <option value="">
                            Todas las categorías
                        </option>

                        @foreach ($categorias as $categoria)
                            <option value="{{ $categoria['id'] }}" @selected(($filtros['tipo'] ?? '') == $categoria['id'])>
                                {{ $categoria['nombre'] }}
                            </option>
                        @endforeach

                    </select>

                </div>

                <button type="submit" class="btn-buscar">
                    Buscar eventos
                </button>

            </form>

        </div>

    </section>


    <!-- CATEGORIAS -->

    <section class="seccion contenedor" id="categorias">

        <div class="seccion-titulo">

            <div>
                <span class="subtitulo">EXPLORA</span>
                <h2>Explora por categorías</h2>
            </div>

        </div>


        <div class="categorias-grid">

            @foreach ($categorias as $categoria)

                <a class="categoria" href="{{ route('inicio', ['tipo' => $categoria['id']]) }}#eventos">
                    <h3>{{ $categoria['nombre'] }}</h3>

                </a>

            @endforeach

        </div>
    </section>


    <!-- EVENTOS DESTACADOS -->

    <section class="seccion contenedor" id="eventos">

        <div class="seccion-titulo">

            <div>
                <span class="subtitulo">NO TE LOS PIERDAS</span>
                <h2>Eventos destacados</h2>
            </div>

        </div>


        @if ($errorServicio)
            <div class="mensaje-error">No se pudieron cargar los eventos en este momento. Inténtalo nuevamente.</div>
        @endif

        <div class="eventos-grid">

    @forelse ($eventos as $evento)

        <article class="evento-card">

            @php $imagen = \App\Support\ImagenCategoria::paraEvento($evento); @endphp
            <div class="evento-imagen imagen-musica{{ $imagen ? ' evento-imagen-foto' : '' }}"
                 @if ($imagen) style="--imagen: url('{{ $imagen }}')" @endif>
                <span>{{ strtoupper($evento['tipos_evento']['nombre'] ?? 'EVENTO') }}</span>
            </div>

            <div class="evento-info">

                <span class="evento-categoria">
                    {{ $evento['tipos_evento']['nombre'] ?? 'Sin categoría' }}
                </span>

                <h3>{{ $evento['nombre'] }}</h3>

                <p>
                    {{ $evento['descripcion'] ?? 'Descubre esta experiencia en Eventify.' }}
                </p>

                <div class="evento-detalle">

                    <span class="detalle-item">

                        <svg viewBox="0 0 24 24"
                             width="17"
                             height="17"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.7">

                            <rect x="3" y="5" width="18" height="16" rx="2"/>
                            <path d="M16 3v4M8 3v4M3 10h18"/>

                        </svg>

                        {{ \Carbon\Carbon::parse($evento['fecha_inicio'])->format('d/m/Y H:i') }}

                    </span>

                    <span class="detalle-item">

                        <svg viewBox="0 0 24 24"
                             width="17"
                             height="17"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.7">

                            <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0z"/>
                            <circle cx="12" cy="10" r="2.5"/>

                        </svg>

                        {{ $evento['ubicacion'] }}

                    </span>

                </div>

                <a href="{{ route('eventos.detalle', $evento['id']) }}" class="btn-evento">
                    Ver detalles
                </a>

            </div>

        </article>

    @empty

        <div class="eventos-vacios">
            @if (!empty($filtros['q']) || !empty($filtros['tipo']))
                <h3>No encontramos eventos con esos filtros</h3>
                <p><a href="{{ route('inicio') }}#eventos">Quitar filtros</a></p>
            @else
                <h3>Próximamente tendremos eventos</h3>
                <p>Estamos preparando nuevas experiencias para ti.</p>
            @endif
        </div>

    @endforelse

</div>

    </section>

@endsection
