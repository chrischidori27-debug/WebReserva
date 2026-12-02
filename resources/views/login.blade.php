
@extends('layouts.principal')

@section('titulo', 'Iniciar sesión')

@section('contenido')

<section class="auth-seccion">

    <div class="auth-contenedor">

        <div class="auth-encabezado">

            <a href="/" class="auth-logo">
                Eventify<span>.</span>
            </a>

            <h1>¡Qué bueno tenerte de vuelta!</h1>

            <p>
                Inicia sesión para descubrir y reservar tus próximos eventos.
            </p>

        </div>

        <form class="auth-formulario" id="formLogin" action="{{ url('/login') }}" method="POST">
            @csrf
                @if ($errors->any())
                <div class="mensaje-error">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif
            <div class="form-grupo">

                <label for="correo">Correo electrónico</label>

                <input
                    type="email"
                    id="correo"
                    name="correo"
                    value="{{ old('correo') }}"
                    placeholder="nombre@ejemplo.com"
                    maxlength="254"
                    pattern="[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}"
                    title="Usa el formato nombre@dominio.com"
                    autocomplete="email"
                    required
                >

            </div>

            <div class="form-grupo">

                <label for="contrasena">Contraseña</label>

                <input
                    type="password"
                    id="contrasena"
                    name="contrasena"
                    placeholder="Ingresa tu contraseña"
                    autocomplete="current-password"
                    required
                >

            </div>

            <button type="submit" class="auth-boton">
                Iniciar sesión
            </button>

        </form>
        <div class="auth-pie">

            <p>
                ¿Todavía no tienes una cuenta?
                <a href="/registro">Regístrate</a>
            </p>

        </div>

    </div>

</section>

@endsection
