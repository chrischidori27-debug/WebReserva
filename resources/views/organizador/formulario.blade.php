@extends('layouts.principal')

@section('titulo', $evento ? 'Editar evento' : 'Crear evento')

@section('contenido')
@php
    $valor = fn ($campo, $defecto = '') => old($campo, $evento[$campo] ?? $defecto);
    $fecha = fn ($campo) => old($campo, isset($evento[$campo]) ? \Carbon\Carbon::parse($evento[$campo])->format('Y-m-d\TH:i') : '');
    $fotos = collect($evento['fotos_evento'] ?? [])->sortBy('orden')->values();
    $finalizado = ($evento['estado'] ?? '') === 'finalizado';
    $estadoActual = $valor('estado', 'borrador');
@endphp
<div class="panel-layout">
    @include('partials.menu-organizador')

    <div class="panel-principal">

        <nav class="migas" aria-label="Ruta de navegación">
            <a href="{{ route('organizador.eventos') }}">Mis eventos</a>
            <span>/</span>
            <span class="miga-actual">{{ $evento ? 'Editar evento' : 'Crear evento' }}</span>
        </nav>

        <h1 class="titulo-pagina">{{ $evento ? 'Editar evento' : 'Crear evento' }}</h1>
        <p class="texto-suave subtitulo-pagina">
            {{ $evento ? 'Modifica los datos de tu evento.' : 'Completa los datos para publicar tu evento en Eventify.' }}
        </p>

        <form class="tarjeta-panel auth-formulario formulario-evento" method="POST" enctype="multipart/form-data"
              action="{{ $evento ? route('organizador.eventos.actualizar', $evento['id']) : route('organizador.eventos.guardar') }}">
            @csrf
            @if ($evento) @method('PUT') @endif

            @if ($errors->any())
                <div class="mensaje-error">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
            @endif

            <div class="form-grupo">
                <label for="nombre">Nombre del evento</label>
                <input type="text" id="nombre" name="nombre" value="{{ $valor('nombre') }}" minlength="3" maxlength="150" placeholder="Ej. Noche de Jazz en Vivo" required>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="tipo_evento_id">Tipo de evento</label>
                    <select id="tipo_evento_id" name="tipo_evento_id" required>
                        <option value="">Selecciona una categoría</option>
                        @foreach ($categorias as $categoria)
                            <option value="{{ $categoria['id'] }}" @selected($valor('tipo_evento_id') == $categoria['id'])>{{ $categoria['nombre'] }}</option>
                        @endforeach
                    </select>
                </div>

                @unless ($finalizado)
                    <div class="form-grupo">
                        <label for="estado">Estado</label>
                        <select id="estado" name="estado">
                            @foreach (['borrador' => 'Borrador', 'publicado' => 'Publicado', 'cancelado' => 'Cancelado'] as $clave => $texto)
                                <option value="{{ $clave }}" @selected($estadoActual === $clave)>{{ $texto }}</option>
                            @endforeach
                        </select>
                    </div>
                @endunless
            </div>

            <div class="form-grupo">
                <label for="descripcion">Descripción</label>
                <textarea id="descripcion" name="descripcion" rows="5" maxlength="2000" placeholder="Describe de qué trata el evento...">{{ $valor('descripcion') }}</textarea>
            </div>

            <div class="form-grupo">
                <label for="ubicacion">Ubicación</label>
                <input type="text" id="ubicacion" name="ubicacion" value="{{ $valor('ubicacion') }}" maxlength="200" placeholder="Lugar y ciudad del evento" required>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="fecha_inicio">Fecha y hora de inicio</label>
                    <input type="datetime-local" id="fecha_inicio" name="fecha_inicio" value="{{ $fecha('fecha_inicio') }}" @unless ($evento) min="{{ \App\Support\Reglas::minimoDatetimeLocal() }}" @endunless required>
                </div>
                <div class="form-grupo">
                    <label for="fecha_fin">Fecha y hora de fin</label>
                    <input type="datetime-local" id="fecha_fin" name="fecha_fin" value="{{ $fecha('fecha_fin') }}" required>
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="precio">Precio por entrada (Bs)</label>
                    <input type="number" id="precio" name="precio" step="0.01" min="0" value="{{ $valor('precio', '0') }}" required>
                </div>
                <div class="form-grupo">
                    <label for="cupo">Cupo (cantidad de entradas)</label>
                    <input type="number" id="cupo" name="cupo" min="{{ max(1, (int) ($evento['entradas_vendidas'] ?? 0)) }}" value="{{ $valor('cupo') }}" required>
                </div>
            </div>

            @if ($pedirTelefono)
                <div class="form-grupo">
                    <label for="telefono">Teléfono de contacto</label>
                    <input type="tel" id="telefono" name="telefono" value="{{ old('telefono') }}" placeholder="Ej. 70000000" autocomplete="tel" inputmode="tel" maxlength="25" pattern="\+?[0-9 ]{7,25}" data-solo-telefono title="Solo números, espacios y el signo + (7 a 15 dígitos)" required>
                    <p class="texto-suave">Se guardará en tu perfil y los usuarios con sesión lo verán en el detalle del evento.</p>
                </div>
            @elseif ($telefonoPerfil)
                <p class="texto-suave">Contacto que verán los usuarios en el evento: {{ $telefonoPerfil }}</p>
            @endif

            <div class="form-grupo">
                <label for="fotos">Fotografías del evento</label>
                <div class="dropzone" data-dropzone>
                    <strong>Arrastra tus imágenes aquí</strong>
                    <p class="texto-suave">o selecciona archivos desde tu equipo (JPG o PNG, hasta 4 MB, máximo 5)</p>
                    <label for="fotos" class="btn-contorno">Seleccionar archivos</label>
                    <input type="file" id="fotos" name="fotos[]" accept="image/jpeg,image/png" multiple class="sr-only" data-dropzone-input>
                </div>
                <div class="fotos-previas" data-dropzone-previas></div>
            </div>

            @if ($fotos->isNotEmpty())
                <div class="fotos-previas" aria-label="Fotografías actuales">
                    @foreach ($fotos as $indice => $foto)
                        <figure class="foto-previa" style="background-image: url('{{ e($foto['url']) }}')">
                            @if ($indice === 0)
                                <span class="foto-principal">Principal</span>
                            @else
                                <button type="submit" form="foto-principal-{{ $foto['id'] }}" class="foto-hacer-principal">Hacer principal</button>
                            @endif
                            <button type="submit" form="foto-quitar-{{ $foto['id'] }}" class="foto-quitar" aria-label="Quitar fotografía">&times;</button>
                        </figure>
                    @endforeach
                </div>
            @endif

            <div class="formulario-acciones">
                <a href="{{ route('organizador.eventos') }}" class="btn-contorno">Cancelar</a>
                @if ($evento)
                    <button type="submit" name="accion" value="guardar" class="auth-boton">Guardar cambios</button>
                @else
                    <button type="submit" name="accion" value="borrador" class="btn-contorno">Guardar borrador</button>
                    <button type="submit" name="accion" value="publicar" class="auth-boton">Publicar evento</button>
                @endif
            </div>
        </form>

        {{-- Los formularios de las fotos existentes van fuera del formulario principal (HTML no admite formularios anidados). --}}
        @foreach ($fotos as $foto)
            <form id="foto-quitar-{{ $foto['id'] }}" method="POST" data-confirmar="¿Quitar esta fotografía?"
                  action="{{ route('organizador.fotos.eliminar', [$evento['id'], $foto['id']]) }}">@csrf @method('DELETE')</form>
            <form id="foto-principal-{{ $foto['id'] }}" method="POST"
                  action="{{ route('organizador.fotos.principal', [$evento['id'], $foto['id']]) }}">@csrf @method('PATCH')</form>
        @endforeach

    </div>
</div>
@endsection
