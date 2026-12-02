<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\EventoController;
use App\Http\Controllers\OrganizadorEventoController;
use App\Http\Controllers\ReservaController;
use App\Http\Controllers\PerfilController;

Route::get('/', [EventoController::class, 'inicio'])->name('inicio');
Route::get('/eventos', [EventoController::class, 'listado'])->name('eventos.listado');
Route::get('/eventos/{id}', [EventoController::class, 'detalle'])
    ->where('id', '[A-Za-z0-9-]+')
    ->name('eventos.detalle');

Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
Route::get('/registro', [AuthController::class, 'registerForm'])->name('registro');
Route::post('/registro', [AuthController::class, 'register'])->name('registro.submit');
Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('supabase.auth')
    ->name('logout');

// Usuarios autenticados: reserva y pago (via funciones SQL) y consulta de reservas propias
Route::middleware('supabase.auth')->group(function () {
    Route::post('/eventos/{id}/reservar', [ReservaController::class, 'comprar'])
        ->where('id', '[A-Za-z0-9-]+')
        ->name('reservas.comprar');
    Route::get('/mis-reservas', [ReservaController::class, 'index'])->name('reservas.index');
    Route::get('/reservas/{id}', [ReservaController::class, 'mostrar'])
        ->where('id', '[A-Za-z0-9-]+')->name('reservas.mostrar');
    Route::post('/reservas/{id}/pagar', [ReservaController::class, 'pagar'])
        ->where('id', '[A-Za-z0-9-]+')->name('reservas.pagar');
    Route::post('/reservas/{id}/cancelar', [ReservaController::class, 'cancelar'])
        ->where('id', '[A-Za-z0-9-]+')->name('reservas.cancelar');

    // Perfil: editar datos exige confirmar con la contraseña (con límite de intentos).
    Route::get('/mi-perfil', [PerfilController::class, 'editar'])->name('perfil.editar');
    Route::put('/mi-perfil', [PerfilController::class, 'actualizar'])
        ->middleware('throttle:5,1')
        ->name('perfil.actualizar');
});

// Usuarios (y administradores): gestion de sus propios eventos
Route::middleware(['supabase.auth', 'rol:usuario,administrador'])
    ->prefix('organizador')
    ->group(function () {
        Route::get('/', [OrganizadorEventoController::class, 'resumen'])->name('organizador.resumen');
        Route::get('/reservas', [OrganizadorEventoController::class, 'reservas'])->name('organizador.reservas');
        Route::get('/eventos', [OrganizadorEventoController::class, 'index'])->name('organizador.eventos');
        Route::get('/eventos/nuevo', [OrganizadorEventoController::class, 'crear'])->name('organizador.eventos.crear');
        Route::post('/eventos', [OrganizadorEventoController::class, 'guardar'])->name('organizador.eventos.guardar');
        Route::get('/eventos/{id}/asistentes', [OrganizadorEventoController::class, 'asistentes'])
            ->where('id', '[A-Za-z0-9-]+')->name('organizador.eventos.asistentes');
        Route::get('/eventos/{id}/editar', [OrganizadorEventoController::class, 'editar'])
            ->where('id', '[A-Za-z0-9-]+')->name('organizador.eventos.editar');
        Route::put('/eventos/{id}', [OrganizadorEventoController::class, 'actualizar'])
            ->where('id', '[A-Za-z0-9-]+')->name('organizador.eventos.actualizar');
        Route::patch('/eventos/{id}/estado', [OrganizadorEventoController::class, 'cambiarEstado'])
            ->where('id', '[A-Za-z0-9-]+')->name('organizador.eventos.estado');
        Route::delete('/eventos/{id}/fotos/{foto}', [OrganizadorEventoController::class, 'eliminarFoto'])
            ->where(['id' => '[A-Za-z0-9-]+', 'foto' => '[A-Za-z0-9-]+'])->name('organizador.fotos.eliminar');
        Route::patch('/eventos/{id}/fotos/{foto}/principal', [OrganizadorEventoController::class, 'fotoPrincipal'])
            ->where(['id' => '[A-Za-z0-9-]+', 'foto' => '[A-Za-z0-9-]+'])->name('organizador.fotos.principal');
    });

// Administradores
Route::middleware(['supabase.auth', 'rol:administrador'])
    ->prefix('admin')
    ->group(function () {
        Route::get('/', [AdminController::class, 'panel'])->name('admin.panel');
        Route::get('/usuarios', [AdminController::class, 'usuarios'])->name('admin.usuarios');
        Route::get('/eventos', [AdminController::class, 'eventos'])->name('admin.eventos');
        Route::get('/reservas', [AdminController::class, 'reservas'])->name('admin.reservas');
        Route::get('/pagos', [AdminController::class, 'pagos'])->name('admin.pagos');
        Route::delete('/eventos/{id}', [AdminController::class, 'eliminarEvento'])
            ->where('id', '[A-Za-z0-9-]+')->name('admin.eventos.eliminar');
        Route::delete('/usuarios/{id}', [AdminController::class, 'eliminarUsuario'])
            ->where('id', '[A-Za-z0-9-]+')->name('admin.usuarios.eliminar');
        Route::delete('/reservas/{id}', [AdminController::class, 'eliminarReserva'])
            ->where('id', '[A-Za-z0-9-]+')->name('admin.reservas.eliminar');
        Route::patch('/pagos/{id}/estado', [AdminController::class, 'actualizarPago'])
            ->where('id', '[A-Za-z0-9-]+')->name('admin.pagos.estado');
        Route::patch('/eventos/{id}/estado', [AdminController::class, 'cambiarEstadoEvento'])
            ->where('id', '[A-Za-z0-9-]+')->name('admin.eventos.estado');
        Route::patch('/usuarios/{id}/rol', [AdminController::class, 'cambiarRol'])
            ->where('id', '[A-Za-z0-9-]+')->name('admin.usuarios.rol');
    });
