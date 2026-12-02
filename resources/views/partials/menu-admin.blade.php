<aside class="panel-lateral">
    <p class="panel-lateral-titulo">Administración</p>
    <nav>
        <a href="{{ route('admin.panel') }}" @class(['activo' => request()->routeIs('admin.panel')])>Resumen</a>
        <a href="{{ route('admin.usuarios') }}" @class(['activo' => request()->routeIs('admin.usuarios')])>Usuarios</a>
        <a href="{{ route('admin.eventos') }}" @class(['activo' => request()->routeIs('admin.eventos')])>Eventos</a>
        <a href="{{ route('admin.reservas') }}" @class(['activo' => request()->routeIs('admin.reservas')])>Reservas</a>
        <a href="{{ route('admin.pagos') }}" @class(['activo' => request()->routeIs('admin.pagos')])>Pagos</a>
    </nav>
</aside>
