-- =====================================================================
-- Eventify: rol "usuario" (cliente + organizador) y lista de asistentes
-- Ejecutar en Supabase > SQL Editor. Todo es ADITIVO: no borra tablas,
-- datos ni politicas existentes. Los valores de rol en public.usuarios
-- no se modifican ('cliente' y 'organizador' siguen siendo validos).
-- =====================================================================

-- 0. DIAGNOSTICO (solo lectura). Revisa antes de continuar.
-- 0.a Politicas actuales de las tablas implicadas:
--   select tablename, policyname, cmd, roles, qual, with_check
--   from pg_policies where schemaname = 'public'
--     and tablename in ('eventos', 'reservas', 'usuarios') order by 1, 3;
-- 0.b Comprobar que comprar_entradas es SECURITY DEFINER (prosecdef = true):
--   select proname, prosecdef from pg_proc
--   where proname = 'comprar_entradas' and pronamespace = 'public'::regnamespace;

-- 1. Cualquier usuario autenticado puede crear eventos propios.
--    Las politicas RLS permisivas se suman (OR) con las existentes.
drop policy if exists "usuarios_crean_eventos_propios" on public.eventos;
create policy "usuarios_crean_eventos_propios"
  on public.eventos for insert to authenticated
  with check (organizador_id = auth.uid() and entradas_vendidas = 0);

-- 2. Y editar solo los eventos que son suyos.
drop policy if exists "usuarios_editan_eventos_propios" on public.eventos;
create policy "usuarios_editan_eventos_propios"
  on public.eventos for update to authenticated
  using (organizador_id = auth.uid())
  with check (organizador_id = auth.uid());

-- 3. Nadie puede reservar en su propio evento (aunque llame a la API directamente).
create or replace function public.impedir_reserva_en_evento_propio()
returns trigger
language plpgsql
security definer
set search_path = public
as $$
begin
  if exists (
    select 1 from public.eventos e
    where e.id = new.evento_id and e.organizador_id = new.cliente_id
  ) then
    raise exception 'No puedes reservar entradas en tu propio evento';
  end if;
  return new;
end;
$$;

drop trigger if exists trg_reserva_evento_propio on public.reservas;
create trigger trg_reserva_evento_propio
  before insert on public.reservas
  for each row execute function public.impedir_reserva_en_evento_propio();

-- 4. Asistentes de un evento: solo el organizador del evento (o un administrador).
--    SECURITY DEFINER porque las politicas de usuarios no dejan leer perfiles ajenos.
--    Los ids se manejan como texto para no depender de su tipo (uuid/bigint).
create or replace function public.asistentes_evento(p_evento_id text)
returns table (
  reserva_id text,
  cliente_id text,
  nombre text,
  email text,
  cantidad integer,
  monto_total numeric,
  estado text,
  creado_en timestamptz
)
language plpgsql
stable
security definer
set search_path = public
as $$
begin
  if auth.uid() is null then
    raise exception 'Debes iniciar sesión';
  end if;

  if not exists (
    select 1 from public.eventos e
    where e.id::text = p_evento_id
      and (
        e.organizador_id = auth.uid()
        or exists (select 1 from public.usuarios u where u.id = auth.uid() and u.rol = 'administrador')
      )
  ) then
    raise exception 'No tienes permiso para ver los asistentes de este evento';
  end if;

  return query
    select r.id::text, r.cliente_id::text, u.nombre::text, u.email::text,
           r.cantidad::integer, r.monto_total::numeric, r.estado::text, r.creado_en::timestamptz
    from public.reservas r
    join public.usuarios u on u.id = r.cliente_id
    where r.evento_id::text = p_evento_id
    order by r.creado_en desc;
end;
$$;

revoke all on function public.asistentes_evento(text) from public, anon;
grant execute on function public.asistentes_evento(text) to authenticated;
