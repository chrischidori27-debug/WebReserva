{{-- Paginación: requiere $pagina y $totalPaginas; conserva los filtros de la URL actual. --}}
@if ($totalPaginas > 1)
    <nav class="paginacion" aria-label="Paginación">
        @if ($pagina > 1)
            <a href="{{ request()->fullUrlWithQuery(['pagina' => $pagina - 1]) }}" class="pagina-boton">&lsaquo; Anterior</a>
        @endif

        @for ($i = 1; $i <= $totalPaginas; $i++)
            <a href="{{ request()->fullUrlWithQuery(['pagina' => $i]) }}"
               @class(['pagina-boton', 'activa' => $i === $pagina])
               @if ($i === $pagina) aria-current="page" @endif>{{ $i }}</a>
        @endfor

        @if ($pagina < $totalPaginas)
            <a href="{{ request()->fullUrlWithQuery(['pagina' => $pagina + 1]) }}" class="pagina-boton">Siguiente &rsaquo;</a>
        @endif
    </nav>
@endif
