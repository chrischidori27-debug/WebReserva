@extends('layouts.principal')

@section('titulo', 'Mi perfil')

@section('contenido')
<section class="seccion contenedor">
    <div class="seccion-titulo">
        <div>
            <span class="subtitulo">TU CUENTA</span>
            <h2>Mi perfil</h2>
        </div>
    </div>

    <form class="auth-formulario formulario-ancho" method="POST" action="{{ route('perfil.actualizar') }}">
        @csrf
        @method('PUT')

        @if ($errors->any())
            <div class="mensaje-error">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif

        <div class="form-grupo">
            <label for="nombre">Nombre completo</label>
            <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $perfil['nombre']) }}" minlength="3" maxlength="255" autocomplete="name" required>
        </div>

        <div class="form-grupo">
            <label for="email">Correo electrónico</label>
            <input type="email" id="email" value="{{ $perfil['email'] }}" disabled>
            <p class="texto-suave">El correo es tu usuario de acceso y no se puede cambiar desde aquí.</p>
        </div>

        <div class="form-grupo">
            <label for="telefono">Teléfono de contacto</label>
            <input type="tel" id="telefono" name="telefono" value="{{ old('telefono', $perfil['telefono']) }}" placeholder="Ej. 70000000" autocomplete="tel" inputmode="tel" maxlength="25" pattern="\+?[0-9 ]{7,25}" data-solo-telefono title="Solo números, espacios y el signo + (7 a 15 dígitos)" required>
            <p class="texto-suave">Los usuarios con sesión lo ven en los eventos que organizas.</p>
        </div>

        <div class="form-grupo">
            <label for="contrasena">Contraseña actual</label>
            <input type="password" id="contrasena" name="contrasena" autocomplete="current-password" placeholder="Confirma los cambios con tu contraseña" required>
        </div>

        <button type="submit" class="auth-boton">Guardar cambios</button>
    </form>
</section>
@endsection
