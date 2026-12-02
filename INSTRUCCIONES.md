# Eventify – actualización según el informe (maquetas Fig. 5 a 11)

Rol único: se mantiene `usuario` + `administrador`. Cliente y organizador siguen siendo un solo rol.

## 1. Antes de empezar
Haz una copia de la carpeta del proyecto. Esta actualización solo SOBRESCRIBE los archivos de este zip
(mismas rutas que el proyecto); no toca `.env`, `vendor`, `node_modules` ni `database/`.

## 2. Supabase (obligatorio, una sola vez)
Abre Supabase > SQL Editor, pega TODO `supabase/reservas_pagos_paneles.sql` y ejecútalo.
Es aditivo y repetible: no borra tablas, datos ni políticas, y no modifica `comprar_entradas`.
Agrega:
- Funciones `reservar_entradas`, `pagar_reserva`, `cancelar_reserva` (reserva pendiente -> pago -> cancelación con devolución de cupo).
- Funciones `reservas_recibidas` y `admin_*` (resumen, reservas, pagos, eliminar reserva/usuario, estado de pago).
- Bucket de Storage público `eventos` (JPG/PNG, 4 MB) y políticas para fotos en `fotos_evento`.

Comprobaciones (solo lectura) están comentadas al final del script. Si `pagos.metodo` tuviera un CHECK que solo
admite 'simulado', amplíalo para 'tarjeta', 'transferencia' y 'qr'.

## 3. Proyecto
1. Copia el contenido del zip sobre tu proyecto (respetando carpetas).
2. En la carpeta del proyecto:
   - `npm run build`   (o deja `npm run dev` abierto)
   - `php artisan optimize:clear`
   - `php artisan serve`
3. Opcional: `php artisan test`.

## 4. Qué cambió (y qué no)
Nuevo / cambiado:
- Menú con avatar y rol, pie de página del diseño; "Eventos" abre el listado nuevo.
- `/eventos`: búsqueda por nombre, categoría, fecha y precio máximo, orden y paginación (6 por página). Solo muestra eventos que no terminaron.
- Detalle: galería, barra de entradas vendidas, selector +/- con total, tarjeta del organizador.
- Reserva en 3 pasos: "Reservar entradas" crea la reserva PENDIENTE; luego se paga (tarjeta, transferencia o QR + referencia) y queda CONFIRMADA.
- Mis reservas: pestañas por estado, paginación, Pagar / Ver detalle / Cancelar.
- Panel del organizador con barra lateral: Resumen, Mis eventos (estadísticas y búsqueda), Reservas recibidas, Mi perfil.
- Formulario de evento: estado, fechas, precio, cupo y subida de fotografías (arrastrar y soltar, quitar, hacer principal).
- Administración con barra lateral: Resumen (totales, gráfico de la semana, actividad), Usuarios, Eventos, Reservas, Pagos.
No se tocaron: inicio, login, registro, perfil, AuthController, middlewares, ni las tablas.

## 5. Decisiones a conocer
- Una reserva pendiente ocupa cupo hasta que se paga o se cancela (no hay vencimiento automático).
- Una reserva confirmada solo se cancela antes de que empiece el evento; al cancelar, el pago pasa a "reembolsado" y el cupo vuelve.
- El organizador cancela eventos (no los elimina). El administrador puede eliminar eventos sin reservas, reservas y cuentas sin actividad.
- Eliminar cuentas usa una función SQL que borra de `auth.users`; si tu proyecto no lo permite, ese botón mostrará el error de la base.
- Las pruebas se actualizaron al flujo nuevo pero NO se ejecutaron al preparar este paquete (no había PHP disponible).

## 6. Verificación en Supabase para la defensa (sección 8.2 del informe)
Crear evento -> Table Editor > eventos | Registro -> Authentication > Users y tabla usuarios |
Reservar -> reservas (pendiente) y eventos.entradas_vendidas | Pagar -> pagos y reservas (confirmada) |
Cancelar -> reservas (cancelada), pagos (reembolsado) y cupo devuelto | Foto -> Storage > eventos y fotos_evento.
