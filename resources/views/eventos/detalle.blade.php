@extends('layouts.principal')

@section('titulo', $evento['nombre'])

@section('contenido')
@php
    $disponibles = max(0, (int) $evento['cupo'] - (int) $evento['entradas_vendidas']);
    $enVenta = $evento['estado'] === 'publicado'
        && \Carbon\Carbon::parse($evento['fecha_inicio'])->isFuture()
        && $disponibles > 0;
    $esPropio = session()->has('usuario.id') && ($evento['organizador_id'] ?? null) === session('usuario.id');
    $precio = (float) $evento['precio'];
    $maximo = max(1, min(10, $disponibles));
    $porcentaje = (int) $evento['cupo'] > 0 ? min(100, (int) round(((int) $evento['entradas_vendidas'] / (int) $evento['cupo']) * 100)) : 0;

    // Galería: fotos propias del evento; si no hay, la imagen de su categoría.
    $fotos = collect($evento['fotos_evento'] ?? [])->sortBy('orden')->values()
        ->map(fn ($f) => \App\Support\ImagenCategoria::paraEvento(['fotos_evento' => [$f]]))
        ->filter()->values()->all();
    $imagen = $fotos[0] ?? \App\Support\ImagenCategoria::paraEvento($evento);
    $categoria = $evento['tipos_evento']['nombre'] ?? null;
    $nombreOrganizador = $contacto['nombre'] ?? null;
@endphp

<section class="seccion contenedor">

    <nav class="migas" aria-label="Ruta de navegación">
        <a href="{{ route('eventos.listado') }}">Eventos</a>
        @if ($categoria)
            <span>/</span>
            <a href="{{ route('eventos.listado', ['tipo' => $evento['tipo_evento_id'] ?? '']) }}">{{ $categoria }}</a>
        @endif
        <span>/</span>
        <span class="miga-actual">{{ $evento['nombre'] }}</span>
    </nav>

    <div class="detalle-evento">

        <div class="detalle-principal">
            <div class="evento-imagen imagen-musica detalle-foto{{ $imagen ? ' evento-imagen-foto' : '' }}"
                 data-galeria-principal
                 @if ($imagen) style="--imagen: url('{{ $imagen }}')" role="img" aria-label="Imagen de {{ $evento['nombre'] }}" @endif>
                <span>{{ strtoupper($categoria ?? 'EVENTO') }}</span>
            </div>

            @if (count($fotos) > 1)
                <div class="galeria-miniaturas">
                    @foreach ($fotos as $indice => $foto)
                        <button type="button" @class(['miniatura', 'activa' => $indice === 0]) data-galeria-miniatura data-imagen="{{ $foto }}"
                                style="background-image: url('{{ $foto }}')" aria-label="Ver fotografía {{ $indice + 1 }}"></button>
                    @endforeach
                </div>
            @endif

            <div class="chips-fila">
                @if ($categoria)<span class="chip chip-violeta">{{ $categoria }}</span>@endif
                <span class="estado estado-{{ $evento['estado'] }}">{{ ucfirst($evento['estado']) }}</span>
            </div>

            <h1>{{ $evento['nombre'] }}</h1>

            <div class="evento-detalle detalle-fila">
                <span class="detalle-item">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
                    {{ \App\Support\Formato::fecha($evento['fecha_inicio']) }} &middot;
                    {{ \Carbon\Carbon::parse($evento['fecha_inicio'])->format('H:i') }} &ndash; {{ \Carbon\Carbon::parse($evento['fecha_fin'])->format('H:i') }}
                </span>
                <span class="detalle-item">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    {{ $evento['ubicacion'] }}
                </span>
            </div>

            <h2 class="subtitulo-seccion">Acerca del evento</h2>
            <p class="detalle-descripcion">{{ $evento['descripcion'] ?: 'Descubre esta experiencia en Eventify.' }}</p>

            <div class="tarjeta-organizador">
                <span class="avatar avatar-grande" aria-hidden="true">{{ \App\Support\Formato::iniciales($nombreOrganizador ?? 'Organizador') }}</span>
                <div>
                    <p class="texto-suave">Organizado por</p>
                    @if ($nombreOrganizador)
                        <strong>{{ $nombreOrganizador }}</strong>
                        @if (!empty($contacto['telefono']))
                            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $contacto['telefono']) }}" class="contacto-telefono">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>
                                {{ $contacto['telefono'] }}
                            </a>
                        @endif
                    @else
                        <strong>Organizador del evento</strong>
                        <p class="texto-suave">Inicia sesión para ver cómo contactar al organizador.</p>
                    @endif
                </div>
            </div>
            @if ($esPropio)
                <p class="texto-suave">Contacto del organizador: es el que figura en tu perfil.</p>
            @endif
        </div>

        <aside class="panel-compra">
            <p class="texto-suave">Precio por entrada</p>
            <p class="precio">{{ $precio > 0 ? 'Bs ' . rtrim(rtrim(number_format($precio, 2), '0'), '.') : 'Gratis' }}</p>

            <div class="progreso-cabecera">
                <span class="texto-suave">Entradas vendidas</span>
                <span>{{ $evento['entradas_vendidas'] }} / {{ $evento['cupo'] }}</span>
            </div>
            <div class="progreso" role="progressbar" aria-valuenow="{{ $porcentaje }}" aria-valuemin="0" aria-valuemax="100">
                <span style="width: {{ $porcentaje }}%"></span>
            </div>
            <p class="quedan">{{ $disponibles > 0 ? 'Quedan ' . $disponibles . ($disponibles === 1 ? ' entrada' : ' entradas') : 'Entradas agotadas' }}</p>

            @if ($errors->any())
                <div class="mensaje-error">
                    @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif

            @if ($esPropio)
                <p class="aviso-compra">Este evento es tuyo, por lo que no puedes reservar entradas en él.</p>
                <a href="{{ route('organizador.eventos.asistentes', $evento['id']) }}" class="auth-boton boton-enlace">Ver asistentes</a>
            @elseif (!$enVenta)
                <p class="aviso-compra">Este evento no tiene entradas disponibles en este momento.</p>
            @elseif (session()->has('usuario.id'))
                <form action="{{ route('reservas.comprar', $evento['id']) }}" method="POST" class="auth-formulario" data-formulario-compra data-selector-entradas data-precio="{{ $precio }}">
                    @csrf
                    <div class="form-grupo">
                        <label for="cantidad">Cantidad de entradas</label>
                        <div class="selector-cantidad">
                            <button type="button" data-paso="-1" aria-label="Quitar una entrada">&minus;</button>
                            <input type="number" id="cantidad" name="cantidad" min="1" max="{{ $maximo }}" value="{{ old('cantidad', 1) }}" required>
                            <button type="button" data-paso="1" class="mas" aria-label="Agregar una entrada">+</button>
                        </div>
                    </div>

                    <dl class="resumen-compra">
                        <div><dt>Precio unitario</dt><dd>Bs {{ number_format($precio, 2) }}</dd></div>
                        <div><dt>Cantidad</dt><dd data-cantidad-texto>{{ old('cantidad', 1) }}</dd></div>
                        <div class="resumen-total"><dt>Total</dt><dd data-total-texto>Bs {{ number_format($precio * (int) old('cantidad', 1), 2) }}</dd></div>
                    </dl>

                    <button type="submit" class="auth-boton">Reservar entradas</button>
                    <p class="aviso-compra centrado">Pago simulado &middot; sin cargos reales</p>
                </form>
            @else
                <a href="{{ route('login') }}" class="auth-boton boton-enlace">Inicia sesión para reservar</a>
            @endif
        </aside>

    </div>
</section>
@endsection
