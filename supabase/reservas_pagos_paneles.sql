-- =====================================================================
-- Eventify: reserva pendiente -> pago simulado, cancelacion de reservas,
-- fotografias de eventos (Storage) y datos para los paneles.
--
-- ADITIVO E IDEMPOTENTE: no borra tablas, datos ni politicas existentes.
-- No modifica comprar_entradas (sigue existiendo, ya no la usa la web).
-- Ejecutar en Supabase > SQL Editor, completo, una sola vez (se puede repetir).
--
-- Requisitos previos (ya incluidos en el script principal del proyecto):
--   * tablas usuarios, eventos, fotos_evento, reservas, pagos
--   * trigger proteger_evento() que usa la variable app.compra
-- =====================================================================


-- ---------------------------------------------------------------------
-- 0. Funcion auxiliar (misma definicion que el script principal)
-- ---------------------------------------------------------------------
create or replace function public.es_admin()
returns boolean
language sql
stable
security definer
set search_path = public
as $$
    select exists (
        select 1 from public.usuarios
        where id = auth.uid() and rol = 'administrador'
    );
$$;


-- ---------------------------------------------------------------------
-- 1. reservar_entradas: crea una reserva PENDIENTE y descuenta el cupo
--    (mismas validaciones que comprar_entradas + no reservar en el propio evento)
-- ---------------------------------------------------------------------
create or replace function public.reservar_entradas(p_evento_id uuid, p_cantidad integer)
returns json
language plpgsql
security definer
set search_path = public
as $$
declare
    v_usuario uuid := auth.uid();
    v_evento  public.eventos%rowtype;
    v_reserva public.reservas%rowtype;
    v_total   numeric(10, 2);
begin
    if v_usuario is null then
        raise exception 'Debes iniciar sesión para reservar entradas.';
    end if;
    if not exists (select 1 from public.usuarios where id = v_usuario) then
        raise exception 'No se encontró tu perfil de usuario.';
    end if;
    if p_cantidad is null or p_cantidad < 1 then
        raise exception 'La cantidad debe ser al menos 1.';
    end if;
    if p_cantidad > 10 then
        raise exception 'Puedes reservar hasta 10 entradas por compra.';
    end if;

    select * into v_evento from public.eventos where id = p_evento_id for update;

    if not found then
        raise exception 'El evento no existe.';
    end if;
    if v_evento.organizador_id = v_usuario then
        raise exception 'No puedes reservar entradas en tu propio evento.';
    end if;
    if v_evento.estado <> 'publicado' then
        raise exception 'El evento no está disponible para la venta.';
    end if;
    if v_evento.fecha_inicio <= now() then
        raise exception 'El evento ya comenzó o ya pasó.';
    end if;
    if v_evento.cupo - v_evento.entradas_vendidas < p_cantidad then
        raise exception 'No hay cupo suficiente: quedan % entradas.',
            greatest(v_evento.cupo - v_evento.entradas_vendidas, 0);
    end if;

    v_total := round(v_evento.precio * p_cantidad, 2);

    insert into public.reservas (cliente_id, evento_id, cantidad, precio_unitario, monto_total, estado)
    values (v_usuario, v_evento.id, p_cantidad, v_evento.precio, v_total, 'pendiente')
    returning * into v_reserva;

    perform set_config('app.compra', 'on', true);
    update public.eventos
    set entradas_vendidas = entradas_vendidas + p_cantidad
    where id = v_evento.id;
    perform set_config('app.compra', 'off', true);

    return to_json(v_reserva);
end;
$$;

revoke all on function public.reservar_entradas(uuid, integer) from public, anon;
grant execute on function public.reservar_entradas(uuid, integer) to authenticated;


-- ---------------------------------------------------------------------
-- 2. pagar_reserva: registra el pago simulado y confirma la reserva
--    El monto lo toma de la reserva; el cliente solo elige metodo y referencia.
-- ---------------------------------------------------------------------
create or replace function public.pagar_reserva(
    p_reserva_id uuid,
    p_metodo     text,
    p_referencia text default null
)
returns json
language plpgsql
security definer
set search_path = public
as $$
declare
    v_usuario uuid := auth.uid();
    v_metodo  text := lower(coalesce(trim(p_metodo), ''));
    v_reserva public.reservas%rowtype;
    v_evento  public.eventos%rowtype;
    v_ref     text;
begin
    if v_usuario is null then
        raise exception 'Debes iniciar sesión para pagar.';
    end if;
    if v_metodo not in ('tarjeta', 'transferencia', 'qr') then
        raise exception 'Selecciona un método de pago válido.';
    end if;

    select * into v_reserva
    from public.reservas
    where id = p_reserva_id and cliente_id = v_usuario
    for update;

    if not found then
        raise exception 'La reserva no existe.';
    end if;
    if v_reserva.estado <> 'pendiente' then
        raise exception 'Esta reserva ya no está pendiente de pago.';
    end if;

    select * into v_evento from public.eventos where id = v_reserva.evento_id;
    if v_evento.estado <> 'publicado' or v_evento.fecha_inicio <= now() then
        raise exception 'El evento ya no está disponible para pagar esta reserva.';
    end if;

    v_ref := nullif(left(trim(coalesce(p_referencia, '')), 40), '');
    if v_ref is null then
        v_ref := 'SIM-' || upper(substr(md5(random()::text || clock_timestamp()::text), 1, 8));
    end if;

    insert into public.pagos (reserva_id, monto, metodo, estado, referencia, pagado_en)
    values (v_reserva.id, v_reserva.monto_total, v_metodo, 'pagado', v_ref, now());

    update public.reservas set estado = 'confirmada' where id = v_reserva.id;

    return json_build_object(
        'reserva_id', v_reserva.id,
        'metodo', v_metodo,
        'referencia', v_ref,
        'monto', v_reserva.monto_total
    );
end;
$$;

revoke all on function public.pagar_reserva(uuid, text, text) from public, anon;
grant execute on function public.pagar_reserva(uuid, text, text) to authenticated;


-- ---------------------------------------------------------------------
-- 3. cancelar_reserva: cancela una reserva propia y devuelve el cupo
--    Una reserva CONFIRMADA solo se cancela antes de que empiece el evento.
-- ---------------------------------------------------------------------
create or replace function public.cancelar_reserva(p_reserva_id uuid)
returns json
language plpgsql
security definer
set search_path = public
as $$
declare
    v_usuario uuid := auth.uid();
    v_reserva public.reservas%rowtype;
    v_evento  public.eventos%rowtype;
begin
    if v_usuario is null then
        raise exception 'Debes iniciar sesión para cancelar una reserva.';
    end if;

    select * into v_reserva
    from public.reservas
    where id = p_reserva_id and cliente_id = v_usuario
    for update;

    if not found then
        raise exception 'La reserva no existe.';
    end if;
    if v_reserva.estado = 'cancelada' then
        raise exception 'La reserva ya está cancelada.';
    end if;

    select * into v_evento from public.eventos where id = v_reserva.evento_id for update;

    if v_reserva.estado = 'confirmada' and v_evento.fecha_inicio <= now() then
        raise exception 'No se puede cancelar una reserva de un evento que ya comenzó.';
    end if;

    update public.reservas set estado = 'cancelada'
    where id = v_reserva.id
    returning * into v_reserva;

    update public.pagos set estado = 'reembolsado'
    where reserva_id = v_reserva.id and estado = 'pagado';

    perform set_config('app.compra', 'on', true);
    update public.eventos
    set entradas_vendidas = greatest(entradas_vendidas - v_reserva.cantidad, 0)
    where id = v_evento.id;
    perform set_config('app.compra', 'off', true);

    return to_json(v_reserva);
end;
$$;

revoke all on function public.cancelar_reserva(uuid) from public, anon;
grant execute on function public.cancelar_reserva(uuid) to authenticated;


-- ---------------------------------------------------------------------
-- 4. reservas_recibidas: reservas de los eventos del organizador autenticado
-- ---------------------------------------------------------------------
create or replace function public.reservas_recibidas()
returns table (
    reserva_id     text,
    evento_id      text,
    evento_nombre  text,
    cliente_nombre text,
    cliente_email  text,
    cantidad       integer,
    monto_total    numeric,
    estado         text,
    creado_en      timestamptz
)
language sql
stable
security definer
set search_path = public
as $$
    select r.id::text, e.id::text, e.nombre::text, u.nombre::text, u.email::text,
           r.cantidad::integer, r.monto_total::numeric, r.estado::text, r.creado_en
    from public.reservas r
    join public.eventos  e on e.id = r.evento_id
    join public.usuarios u on u.id = r.cliente_id
    where auth.uid() is not null
      and e.organizador_id = auth.uid()
    order by r.creado_en desc;
$$;

revoke all on function public.reservas_recibidas() from public, anon;
grant execute on function public.reservas_recibidas() to authenticated;


-- ---------------------------------------------------------------------
-- 5. Funciones del panel de administracion (todas exigen ser administrador)
-- ---------------------------------------------------------------------

-- 5.1 Resumen: totales, reservas de los ultimos 7 dias y actividad reciente
create or replace function public.admin_resumen()
returns json
language plpgsql
stable
security definer
set search_path = public
as $$
declare
    v json;
begin
    if not public.es_admin() then
        raise exception 'No tienes permiso para ver el resumen de la plataforma.';
    end if;

    select json_build_object(
        'usuarios',           (select count(*) from public.usuarios),
        'eventos_publicados', (select count(*) from public.eventos where estado = 'publicado'),
        'reservas',           (select count(*) from public.reservas),
        'pagos_total',        (select coalesce(sum(monto), 0) from public.pagos where estado = 'pagado'),
        'reservas_por_dia',   (
            select coalesce(json_agg(json_build_object(
                       'dia', s.dia,
                       'total', (select count(*) from public.reservas r
                                 where (r.creado_en at time zone 'America/La_Paz')::date = s.dia)
                   ) order by s.dia), '[]'::json)
            from (
                select ((now() at time zone 'America/La_Paz')::date - g) as dia
                from generate_series(0, 6) g
            ) s
        ),
        'actividad',          (
            select coalesce(json_agg(a order by a.fecha desc), '[]'::json)
            from (
                select * from (
                    select 'reserva'::text as tipo,
                           (case r.estado
                                when 'cancelada' then 'Reserva cancelada'
                                when 'pendiente' then 'Reserva pendiente'
                                else 'Reserva confirmada'
                            end) || ' · ' || coalesce(e.nombre, 'Evento') as texto,
                           r.creado_en as fecha
                    from public.reservas r
                    left join public.eventos e on e.id = r.evento_id
                    union all
                    select 'usuario'::text, 'Nuevo usuario · ' || u.nombre, u.creado_en
                    from public.usuarios u
                    union all
                    select 'evento'::text, 'Evento publicado · ' || ev.nombre, ev.creado_en
                    from public.eventos ev
                    where ev.estado = 'publicado'
                ) x
                order by x.fecha desc
                limit 8
            ) a
        )
    ) into v;

    return v;
end;
$$;

revoke all on function public.admin_resumen() from public, anon;
grant execute on function public.admin_resumen() to authenticated;

-- 5.2 Todas las reservas con su cliente, evento y ultimo pago
create or replace function public.admin_reservas()
returns table (
    reserva_id       text,
    evento_nombre    text,
    cliente_nombre   text,
    cliente_email    text,
    cantidad         integer,
    monto_total      numeric,
    estado           text,
    creado_en        timestamptz,
    pago_estado      text,
    pago_metodo      text,
    pago_referencia  text
)
language plpgsql
stable
security definer
set search_path = public
as $$
begin
    if not public.es_admin() then
        raise exception 'No tienes permiso para ver las reservas.';
    end if;

    return query
        select r.id::text, e.nombre::text, u.nombre::text, u.email::text,
               r.cantidad::integer, r.monto_total::numeric, r.estado::text, r.creado_en,
               p.estado::text, p.metodo::text, p.referencia::text
        from public.reservas r
        left join public.eventos  e on e.id = r.evento_id
        left join public.usuarios u on u.id = r.cliente_id
        left join lateral (
            select pg.estado, pg.metodo, pg.referencia
            from public.pagos pg
            where pg.reserva_id = r.id
            order by pg.pagado_en desc nulls last
            limit 1
        ) p on true
        order by r.creado_en desc;
end;
$$;

revoke all on function public.admin_reservas() from public, anon;
grant execute on function public.admin_reservas() to authenticated;

-- 5.3 Todos los pagos
create or replace function public.admin_pagos()
returns table (
    pago_id        text,
    reserva_id     text,
    evento_nombre  text,
    cliente_nombre text,
    monto          numeric,
    metodo         text,
    estado         text,
    referencia     text,
    pagado_en      timestamptz
)
language plpgsql
stable
security definer
set search_path = public
as $$
begin
    if not public.es_admin() then
        raise exception 'No tienes permiso para ver los pagos.';
    end if;

    return query
        select pg.id::text, r.id::text, e.nombre::text, u.nombre::text,
               pg.monto::numeric, pg.metodo::text, pg.estado::text, pg.referencia::text, pg.pagado_en
        from public.pagos pg
        join public.reservas r on r.id = pg.reserva_id
        left join public.eventos  e on e.id = r.evento_id
        left join public.usuarios u on u.id = r.cliente_id
        order by pg.pagado_en desc nulls last;
end;
$$;

revoke all on function public.admin_pagos() from public, anon;
grant execute on function public.admin_pagos() to authenticated;

-- 5.4 Actualizar el estado de un pago
create or replace function public.admin_actualizar_pago(p_pago_id uuid, p_estado text)
returns json
language plpgsql
security definer
set search_path = public
as $$
declare
    v_pago public.pagos%rowtype;
begin
    if not public.es_admin() then
        raise exception 'No tienes permiso para modificar pagos.';
    end if;
    if p_estado not in ('pendiente', 'pagado', 'fallido', 'reembolsado') then
        raise exception 'Estado de pago no válido.';
    end if;

    update public.pagos set estado = p_estado where id = p_pago_id returning * into v_pago;

    if not found then
        raise exception 'El pago no existe.';
    end if;

    return to_json(v_pago);
end;
$$;

revoke all on function public.admin_actualizar_pago(uuid, text) from public, anon;
grant execute on function public.admin_actualizar_pago(uuid, text) to authenticated;

-- 5.5 Eliminar una reserva (devuelve el cupo si todavia lo ocupaba)
create or replace function public.admin_eliminar_reserva(p_reserva_id uuid)
returns json
language plpgsql
security definer
set search_path = public
as $$
declare
    v_reserva public.reservas%rowtype;
begin
    if not public.es_admin() then
        raise exception 'No tienes permiso para eliminar reservas.';
    end if;

    select * into v_reserva from public.reservas where id = p_reserva_id for update;
    if not found then
        raise exception 'La reserva no existe.';
    end if;

    if v_reserva.estado <> 'cancelada' then
        perform set_config('app.compra', 'on', true);
        update public.eventos
        set entradas_vendidas = greatest(entradas_vendidas - v_reserva.cantidad, 0)
        where id = v_reserva.evento_id;
        perform set_config('app.compra', 'off', true);
    end if;

    delete from public.pagos    where reserva_id = v_reserva.id;
    delete from public.reservas where id = v_reserva.id;

    return json_build_object('eliminada', v_reserva.id);
end;
$$;

revoke all on function public.admin_eliminar_reserva(uuid) from public, anon;
grant execute on function public.admin_eliminar_reserva(uuid) to authenticated;

-- 5.6 Eliminar una cuenta (solo si no tiene eventos ni reservas)
--     Borra auth.users; public.usuarios se elimina en cascada.
create or replace function public.admin_eliminar_usuario(p_usuario_id uuid)
returns json
language plpgsql
security definer
set search_path = public
as $$
begin
    if not public.es_admin() then
        raise exception 'No tienes permiso para eliminar cuentas.';
    end if;
    if p_usuario_id = auth.uid() then
        raise exception 'No puedes eliminar tu propia cuenta.';
    end if;
    if not exists (select 1 from public.usuarios where id = p_usuario_id) then
        raise exception 'El usuario no existe.';
    end if;
    if exists (select 1 from public.eventos where organizador_id = p_usuario_id)
       or exists (select 1 from public.reservas where cliente_id = p_usuario_id) then
        raise exception 'No se puede eliminar: el usuario tiene eventos o reservas registrados.';
    end if;

    delete from auth.users where id = p_usuario_id;

    return json_build_object('eliminado', p_usuario_id);
end;
$$;

revoke all on function public.admin_eliminar_usuario(uuid) from public, anon;
grant execute on function public.admin_eliminar_usuario(uuid) to authenticated;


-- ---------------------------------------------------------------------
-- 6. Fotografias de eventos: tabla fotos_evento (politicas ADICIONALES)
--    Las politicas permisivas se suman (OR) con las existentes.
-- ---------------------------------------------------------------------
alter table public.fotos_evento enable row level security;

grant select on public.fotos_evento to anon;
grant select, insert, update, delete on public.fotos_evento to authenticated;

drop policy if exists fotos_lectura_publica on public.fotos_evento;
create policy fotos_lectura_publica on public.fotos_evento for select to anon, authenticated
    using (exists (select 1 from public.eventos e where e.id = evento_id));

drop policy if exists fotos_organizador_insert on public.fotos_evento;
create policy fotos_organizador_insert on public.fotos_evento for insert to authenticated
    with check (exists (
        select 1 from public.eventos e where e.id = evento_id and e.organizador_id = auth.uid()
    ));

drop policy if exists fotos_organizador_update on public.fotos_evento;
create policy fotos_organizador_update on public.fotos_evento for update to authenticated
    using (exists (
        select 1 from public.eventos e where e.id = evento_id and e.organizador_id = auth.uid()
    ))
    with check (exists (
        select 1 from public.eventos e where e.id = evento_id and e.organizador_id = auth.uid()
    ));

drop policy if exists fotos_organizador_delete on public.fotos_evento;
create policy fotos_organizador_delete on public.fotos_evento for delete to authenticated
    using (exists (
        select 1 from public.eventos e where e.id = evento_id and e.organizador_id = auth.uid()
    ));


-- ---------------------------------------------------------------------
-- 7. Storage: bucket publico "eventos" (JPG/PNG, maximo 4 MB por archivo)
--    Cada usuario solo escribe dentro de su carpeta: <auth.uid()>/<evento>/<archivo>
-- ---------------------------------------------------------------------
insert into storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
values ('eventos', 'eventos', true, 4194304, array['image/jpeg', 'image/png'])
on conflict (id) do update
set public = true,
    file_size_limit = 4194304,
    allowed_mime_types = array['image/jpeg', 'image/png'];

drop policy if exists eventos_fotos_lectura on storage.objects;
create policy eventos_fotos_lectura on storage.objects for select to anon, authenticated
    using (bucket_id = 'eventos');

drop policy if exists eventos_fotos_subir on storage.objects;
create policy eventos_fotos_subir on storage.objects for insert to authenticated
    with check (bucket_id = 'eventos' and (storage.foldername(name))[1] = auth.uid()::text);

drop policy if exists eventos_fotos_borrar on storage.objects;
create policy eventos_fotos_borrar on storage.objects for delete to authenticated
    using (bucket_id = 'eventos' and (storage.foldername(name))[1] = auth.uid()::text);


-- ---------------------------------------------------------------------
-- 8. VERIFICACION (opcional, solo lectura)
-- ---------------------------------------------------------------------
-- select proname from pg_proc
--   where pronamespace = 'public'::regnamespace
--     and proname in ('reservar_entradas','pagar_reserva','cancelar_reserva','reservas_recibidas',
--                     'admin_resumen','admin_reservas','admin_pagos','admin_actualizar_pago',
--                     'admin_eliminar_reserva','admin_eliminar_usuario');
-- select id, public from storage.buckets where id = 'eventos';
-- Si pagos.metodo tuviera una restriccion CHECK que solo admita 'simulado', ver:
-- select conname, pg_get_constraintdef(oid) from pg_constraint where conrelid = 'public.pagos'::regclass;
