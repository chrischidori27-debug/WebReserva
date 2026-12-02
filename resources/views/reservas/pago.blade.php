@extends('layouts.principal')

@section('titulo', 'Reserva')

@section('contenido')
@php
    $evento = $reserva['eventos'] ?? null;
    $estado = $reserva['estado'] ?? 'pendiente';
    $pagos = $reserva['pagos'] ?? [];
    $pago = collect($pagos)->firstWhere('estado', 'pagado') ?? ($pagos[0] ?? null);
    $imagen = $evento ? \App\Support\ImagenCategoria::paraEvento($evento) : null;
    $paso = $estado === 'pendiente' ? 2 : 3;
    $total = \App\Support\Formato::bs($reserva['monto_total']);
@endphp

<section class="seccion contenedor">

    <span class="subtitulo">RESERVA</span>
    <h1 class="titulo-pagina">
        @if ($estado === 'pendiente') Confirma tu reserva
        @elseif ($estado === 'confirmada') Reserva confirmada
        @else Reserva cancelada
        @endif
    </h1>

    @if ($estado !== 'cancelada')
        <ol class="pasos" aria-label="Progreso de la reserva">
            @foreach ([1 => 'Entradas', 2 => 'Pago', 3 => 'Confirmación'] as $numero => $texto)
                <li @class(['paso', 'activo' => $numero === $paso, 'completo' => $numero < $paso])>
                    <span class="paso-numero">{{ $numero < $paso ? '✓' : $numero }}</span>
                    <span class="paso-texto">{{ $texto }}</span>
                </li>
            @endforeach
        </ol>
    @endif

    @if ($errors->any())
        <div class="mensaje-error">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="pago-grid">

        <div class="pago-columna">

            <div class="tarjeta-panel">
                <h2>Resumen del evento</h2>
                <div class="resumen-evento">
                    <div class="evento-imagen imagen-musica miniatura-evento{{ $imagen ? ' evento-imagen-foto' : '' }}"
                         @if ($imagen) style="--imagen: url('{{ $imagen }}')" @endif></div>
                    <div>
                        @if ($evento)
                            <span class="chip chip-violeta">{{ $evento['tipos_evento']['nombre'] ?? 'Evento' }}</span>
                            <h3>{{ $evento['nombre'] }}</h3>
                            <p class="texto-suave">{{ \App\Support\Formato::fechaHora($evento['fecha_inicio']) }}</p>
                            <p class="texto-suave">{{ $evento['ubicacion'] }}</p>
                        @else
                            <h3>Evento no disponible</h3>
                            <p class="texto-suave">El evento ya no está publicado.</p>
                        @endif
                    </div>
                </div>
            </div>

            <div class="tarjeta-panel">
                <h2>Datos de la reserva</h2>
                <dl class="lista-datos">
                    <div><dt>Cantidad de entradas</dt><dd>{{ $reserva['cantidad'] }}</dd></div>
                    <div><dt>Precio unitario</dt><dd>{{ \App\Support\Formato::bs($reserva['precio_unitario']) }}</dd></div>
                    <div>
                        <dt>Estado de la reserva</dt>
                        <dd>
                            <span class="estado estado-{{ $estado }}">
                                {{ $estado === 'pendiente' ? 'Pendiente de pago' : ucfirst($estado) }}
                            </span>
                        </dd>
                    </div>
                    @if ($pago)
                        <div><dt>Método de pago</dt><dd>{{ ucfirst($pago['metodo'] ?? '') }}</dd></div>
                        <div><dt>Referencia</dt><dd>{{ $pago['referencia'] ?? '—' }}</dd></div>
                    @endif
                    <div class="dato-total"><dt>Monto total</dt><dd>{{ $total }}</dd></div>
                </dl>
            </div>

        </div>

        <div class="pago-columna">

            @if ($estado === 'pendiente')

                <form class="tarjeta-panel auth-formulario" method="POST" action="{{ route('reservas.pagar', $reserva['id']) }}" data-formulario-compra>
                    @csrf
                    <h2>Método de pago</h2>
                    <p class="texto-suave">Selecciona cómo deseas registrar el pago.</p>

                    @php $metodoActual = old('metodo', 'tarjeta'); @endphp
                    <div class="metodos-pago" role="radiogroup" aria-label="Método de pago">
                        @foreach ([
                            'tarjeta' => ['Tarjeta', 'Pago simulado con tarjeta'],
                            'transferencia' => ['Transferencia bancaria', 'Registra el comprobante'],
                            'qr' => ['Código QR', 'Pago mediante QR'],
                        ] as $valor => [$titulo, $detalle])
                            <label class="metodo-opcion">
                                <input type="radio" name="metodo" value="{{ $valor }}" @checked($metodoActual === $valor)>
                                <span class="metodo-marca" aria-hidden="true"></span>
                                <span>
                                    <strong>{{ $titulo }}</strong>
                                    <small>{{ $detalle }}</small>
                                </span>
                            </label>
                        @endforeach
                    </div>

                    <div class="form-grupo">
                        <label for="referencia">Referencia del pago</label>
                        <input type="text" id="referencia" name="referencia" value="{{ old('referencia') }}" maxlength="40" placeholder="Ej. N.º de comprobante (opcional)">
                    </div>

                    <button type="submit" class="auth-boton">Confirmar y pagar {{ $total }}</button>

                    <p class="aviso-info">Este pago es simulado. No se realiza ningún cargo real.</p>
                </form>

                <form method="POST" action="{{ route('reservas.cancelar', $reserva['id']) }}" data-confirmar="¿Cancelar esta reserva? Las entradas volverán a estar disponibles.">
                    @csrf
                    <button type="submit" class="btn-contorno btn-peligro btn-ancho">Cancelar reserva</button>
                </form>

            @elseif ($estado === 'confirmada')

                <div class="tarjeta-panel confirmacion">
                    <span class="icono-exito" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M5 12l5 5 9-10"/></svg>
                    </span>
                    <h2>¡Reserva confirmada!</h2>
                    <p class="texto-suave">Tu pago simulado quedó registrado. Presenta tu reserva en el acceso al evento.</p>
                    <div class="fila-botones">
                        <a href="{{ route('reservas.index') }}" class="btn-contorno">Ver mis reservas</a>
                        <a href="{{ route('eventos.listado') }}" class="btn-principal">Explorar más eventos</a>
                    </div>
                </div>

            @else

                <div class="tarjeta-panel confirmacion">
                    <h2>Esta reserva fue cancelada</h2>
                    <p class="texto-suave">Las entradas volvieron a estar disponibles.</p>
                    <div class="fila-botones">
                        <a href="{{ route('reservas.index') }}" class="btn-contorno">Volver a mis reservas</a>
                    </div>
                </div>

            @endif

        </div>

    </div>
</section>
@endsection
