<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('titulo') | Eventify</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>

    <!-- BARRA DE NAVEGACION -->

    <header class="navbar">

        <div class="contenedor navbar-contenido">

            <a href="/" class="logo">
                Eventify<span>.</span>
            </a>

            <nav class="menu">
                <a href="/">Inicio</a>
                <a href="/#categorias">Categorías</a>
                <a href="{{ route('eventos.listado') }}" @class(['activo' => request()->routeIs('eventos.listado')])>Eventos</a>
                @if (session()->has('usuario.id'))
                    <a href="{{ route('reservas.index') }}" @class(['activo' => request()->routeIs('reservas.*')])>Mis reservas</a>
                    <a href="{{ route('organizador.eventos') }}" @class(['activo' => request()->routeIs('organizador.*')])>Mis eventos</a>
                    @if (session('rol_interfaz') === 'administrador')
                        <a href="{{ route('admin.panel') }}" @class(['activo' => request()->routeIs('admin.*')])>Administración</a>
                    @endif
                @endif
            </nav>

            <div class="menu-usuario">
                @if (session()->has('usuario.id'))
                    <a href="{{ route('perfil.editar') }}" class="usuario-bloque" title="Editar mi perfil">
                        <span class="usuario-datos">
                            <span class="usuario-nombre">{{ session('usuario.nombre') }}</span>
                            <span class="usuario-rol">{{ session('rol_interfaz') === 'administrador' ? 'Administrador' : 'Usuario' }}</span>
                        </span>
                        <span class="avatar" aria-hidden="true">{{ \App\Support\Formato::iniciales(session('usuario.nombre')) }}</span>
                    </a>
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn-login">Cerrar sesión</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn-login">Iniciar sesión</a>
                    <a href="{{ route('registro') }}" class="btn-registro">Registrarse</a>
                @endif

            </div>

        </div>

    </header>


    <!-- CONTENIDO DE LAS PAGINAS -->

    <main>
        @if (session('mensaje'))
            <div class="mensaje-exito contenedor" role="status">
                {{ session('mensaje') }}
            </div>
        @endif
        @yield('contenido')
    </main>


    <!-- PIE DE PAGINA -->

    <footer class="footer">

        <div class="contenedor footer-contenido">

            <h2>Eventify<span>.</span></h2>

            <p class="copyright">
                © 2026 Eventify. Descubre eventos, vive momentos.
            </p>

            <nav class="footer-enlaces">
                <a href="/">Inicio</a>
                <a href="/#categorias">Categorías</a>
                <a href="{{ route('eventos.listado') }}">Eventos</a>
            </nav>

        </div>

    </footer>

</body>
</html>
