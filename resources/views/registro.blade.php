
@extends('layouts.principal')

@section('titulo', 'Crear cuenta')

@section('contenido')

<section class="auth-seccion">

    <div class="auth-contenedor">

        <div class="auth-encabezado">

            <a href="/" class="auth-logo">
                Eventify<span>.</span>
            </a>

            <h1>Crear una cuenta</h1>

            <p>
                Únete a Eventify y comienza a descubrir nuevas experiencias.
            </p>

        </div>

        <form class="auth-formulario" id="formRegistro" action="{{ url('/registro') }}" method="POST">
            @csrf
            @if ($errors->any())
                <div class="mensaje-error">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif
            <div class="form-grupo">

                <label for="nombre">Nombre completo</label>

                <input
                    type="text"
                    id="nombre"
                    name="nombre"
                    value="{{ old('nombre') }}"
                    minlength="3"
                    maxlength="255"
                    placeholder="Ingresa tu nombre"
                    autocomplete="name"
                    required
                >

            </div>

            <div class="form-grupo">

                <label for="correoRegistro">Correo electrónico</label>

                <input
                    type="email"
                    id="correoRegistro"
                    name="correo"
                    value="{{ old('correo') }}"
                    maxlength="254"
                    pattern="[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}"
                    title="Usa el formato nombre@dominio.com"
                    placeholder="nombre@ejemplo.com"
                    autocomplete="email"
                    required
                >

            </div>

            <div class="form-grupo">

                <label for="telefonoRegistro">Teléfono de contacto</label>

                <input
                    type="tel"
                    id="telefonoRegistro"
                    name="telefono"
                    value="{{ old('telefono') }}"
                    placeholder="Ej. 70000000"
                    autocomplete="tel"
                    inputmode="tel" maxlength="25" pattern="\+?[0-9 ]{7,25}" data-solo-telefono title="Solo números, espacios y el signo + (7 a 15 dígitos)"
                    required
                >

            </div>

            <div class="form-grupo">

                <label for="contrasenaRegistro">Contraseña</label>

                <input
                    type="password"
                    id="contrasenaRegistro"
                    name="contrasena"
                    placeholder="Crea una contraseña"
                    required
                >

            </div>

            <div class="form-grupo">

                <label for="confirmarContrasena">Confirmar contraseña</label>

                <input
                    type="password"
                    id="confirmarContrasena"
                    name="confirmarContrasena"
                    placeholder="Repite tu contraseña"
                    required
                >

            </div>

            <button type="submit" class="auth-boton">
                Crear cuenta
            </button>
            @if (session('mensaje'))
                <div class="mensaje-exito">
                    {{ session('mensaje') }}
                </div>
            @endif
        </form>

        <div class="auth-pie">
        
            <p>
                ¿Ya tienes una cuenta?
                <a href="/login">Inicia sesión</a>
            </p>

        </div>

    </div>

</section>

@endsection
