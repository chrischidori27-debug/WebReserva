{{-- Tabla de usuarios del panel de administración. Requiere $usuarios; $acciones=true agrega eliminar. --}}
@php $acciones = $acciones ?? false; @endphp
<div class="tabla-contenedor">
    <table class="tabla">
        <thead><tr><th>Usuario</th><th>Rol</th><th>Registro</th><th>Acciones</th></tr></thead>
        <tbody>
        @forelse ($usuarios as $u)
            @php $rol = \App\Services\SupabaseService::rolSimplificado($u['rol']); @endphp
            <tr>
                <td>
                    <div class="celda-evento">
                        <span class="avatar" aria-hidden="true">{{ \App\Support\Formato::iniciales($u['nombre']) }}</span>
                        <div><strong>{{ $u['nombre'] }}</strong><p class="texto-suave">{{ $u['email'] }}</p></div>
                    </div>
                </td>
                <td><span class="chip chip-violeta">{{ ucfirst($rol) }}</span></td>
                <td>{{ \App\Support\Formato::fechaCorta($u['creado_en'] ?? null) }}</td>
                <td>
                    @if ($u['id'] === session('usuario.id'))
                        <span class="texto-suave">Tu cuenta</span>
                    @else
                        <div class="acciones-fila">
                            <form method="POST" action="{{ route('admin.usuarios.rol', $u['id']) }}" class="form-linea">
                                @csrf @method('PATCH')
                                <select name="rol" aria-label="Rol de {{ $u['nombre'] }}">
                                    @foreach (['usuario', 'administrador'] as $opcion)
                                        <option value="{{ $opcion }}" @selected($rol === $opcion)>{{ ucfirst($opcion) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn-contorno">Cambiar rol</button>
                            </form>
                            @if ($acciones)
                                <form method="POST" action="{{ route('admin.usuarios.eliminar', $u['id']) }}" data-confirmar="¿Eliminar la cuenta de {{ $u['nombre'] }}? Esta acción no se puede deshacer.">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-contorno btn-peligro">Eliminar</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="texto-suave">No hay usuarios para mostrar.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
