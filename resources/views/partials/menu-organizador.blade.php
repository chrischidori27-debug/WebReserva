<aside class="panel-lateral">
    <p class="panel-lateral-titulo">Panel del organizador</p>
    <nav>
        <a href="{{ route('organizador.resumen') }}" @class(['activo' => request()->routeIs('organizador.resumen')])>Resumen</a>
        <a href="{{ route('organizador.eventos') }}" @class(['activo' => request()->routeIs('organizador.eventos', 'organizador.eventos.*')])>Mis eventos</a>
        <a href="{{ route('organizador.reservas') }}" @class(['activo' => request()->routeIs('organizador.reservas')])>Reservas recibidas</a>
        <a href="{{ route('perfil.editar') }}">Mi perfil</a>
    </nav>
</aside>
