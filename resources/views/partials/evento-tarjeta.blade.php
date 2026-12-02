{{-- Tarjeta del listado de eventos. Requiere $evento. --}}
@php
    $imagen = \App\Support\ImagenCategoria::paraEvento($evento);
    $disponibles = max(0, (int) $evento['cupo'] - (int) $evento['entradas_vendidas']);
@endphp
<article class="evento-card tarjeta-listado">
    <div class="evento-imagen imagen-musica{{ $imagen ? ' evento-imagen-foto' : '' }}"
         @if ($imagen) style="--imagen: url('{{ $imagen }}')" @endif>
        <span class="chip-categoria">{{ $evento['tipos_evento']['nombre'] ?? 'Evento' }}</span>
    </div>

    <div class="evento-info">
        <h3>{{ $evento['nombre'] }}</h3>
        <p class="tarjeta-fecha">{{ \App\Support\Formato::fechaHora($evento['fecha_inicio']) }}</p>
        <p class="tarjeta-lugar">{{ $evento['ubicacion'] }}</p>

        <div class="tarjeta-precio-fila">
            <strong class="tarjeta-precio">{{ (float) $evento['precio'] > 0 ? 'Bs ' . rtrim(rtrim(number_format((float) $evento['precio'], 2), '0'), '.') : 'Gratis' }}</strong>
            <span class="tarjeta-disponibles">
                {{ $disponibles > 0 ? $disponibles . ($disponibles === 1 ? ' entrada disponible' : ' entradas disponibles') : 'Agotado' }}
            </span>
        </div>

        <a href="{{ route('eventos.detalle', $evento['id']) }}" class="btn-bloque">Ver detalles</a>
    </div>
</article>
