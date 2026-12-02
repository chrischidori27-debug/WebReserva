-- =====================================================================
-- Eventify: edicion de perfil (nombre y telefono)
-- Aditivo. No borra datos ni politicas existentes.
-- =====================================================================

-- 1. Cada usuario puede actualizar SU fila de public.usuarios.
--    (Si ya existe una politica equivalente, esta se suma sin conflicto.)
drop policy if exists "usuarios_editan_su_perfil" on public.usuarios;
create policy "usuarios_editan_su_perfil"
  on public.usuarios for update to authenticated
  using (id = auth.uid())
  with check (id = auth.uid());

-- 2. IMPORTANTE: con (1) un usuario podria intentar cambiar su propio rol llamando
--    a la API de Supabase con su token. Este trigger lo impide: solo un administrador
--    puede cambiar roles. Si auth.uid() es null (SQL Editor / service role) se permite.
create or replace function public.proteger_rol_usuario()
returns trigger
language plpgsql
security definer
set search_path = public
as $$
begin
  if auth.uid() is not null
     and new.rol is distinct from old.rol
     and not exists (select 1 from public.usuarios u where u.id = auth.uid() and u.rol = 'administrador')
  then
    raise exception 'No tienes permiso para cambiar el rol';
  end if;
  return new;
end;
$$;

drop trigger if exists trg_proteger_rol_usuario on public.usuarios;
create trigger trg_proteger_rol_usuario
  before update on public.usuarios
  for each row execute function public.proteger_rol_usuario();
