-- =====================================================================
-- Eventify: contacto del organizador en el detalle del evento
-- Aditivo: no modifica tablas ni politicas. Solo crea una funcion.
-- Solo usuarios con sesion (authenticated) pueden consultarla, para no
-- publicar telefonos a visitantes anonimos. Solo eventos publicados.
-- =====================================================================
create or replace function public.contacto_organizador(p_evento_id text)
returns table (nombre text, telefono text)
language sql
stable
security definer
set search_path = public
as $$
  select u.nombre::text, u.telefono::text
  from public.eventos e
  join public.usuarios u on u.id = e.organizador_id
  where e.id::text = p_evento_id
    and e.estado = 'publicado'
    and auth.uid() is not null;
$$;

revoke all on function public.contacto_organizador(text) from public, anon;
grant execute on function public.contacto_organizador(text) to authenticated;

-- Verificacion opcional: el trigger que crea el perfil, ¿copia 'telefono' de los metadatos?
--   select pg_get_functiondef(p.oid) from pg_proc p
--   where p.proname ilike '%usuario%' and p.pronamespace = 'public'::regnamespace;
-- Si no lo copia no pasa nada: Laravel guarda el telefono con un UPDATE tras el registro
-- (requiere que la politica RLS de usuarios permita al usuario actualizar su propia fila).
