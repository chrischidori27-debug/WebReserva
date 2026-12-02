-- =====================================================================
-- Eventify: validaciones a nivel de base de datos
--   - nombres con 3 o mas caracteres (usuarios y eventos)
--   - correo con formato texto@dominio.tld
--   - telefono solo con numeros, espacios y el signo + (al inicio)
--   - eventos nuevos (o con inicio modificado) solo en fecha futura
-- Ejecutar en Supabase > SQL Editor. Es ADITIVO y re-ejecutable: no borra
-- tablas, politicas ni datos (solo normaliza la puntuacion de telefonos
-- que no cumplen el formato, ver paso 1).
-- Refuerza las validaciones de Laravel: asi no se saltan llamando a la API.
-- =====================================================================

-- 0. DIAGNOSTICO (solo lectura). Filas que no cumplen las reglas nuevas:
--   select id, nombre from public.usuarios where char_length(btrim(nombre)) < 3;
--   select id, telefono from public.usuarios where telefono is not null and telefono !~ '^\+?[0-9 ]+$';
--   select id, email from public.usuarios
--     where email !~* '^[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}$';
--   select id, nombre from public.eventos where char_length(btrim(nombre)) < 3;


-- 1. Normalizar telefonos existentes: guiones, parentesis y puntos pasan a espacios.
--    (Solo toca filas que incumplen el formato; los nombres cortos hay que corregirlos a mano.)
update public.usuarios
set telefono = btrim(regexp_replace(telefono, '[^0-9+ ]+', ' ', 'g'))
where telefono is not null
  and telefono !~ '^\+?[0-9 ]+$';


-- 2. Restricciones CHECK. NOT VALID = no revisan las filas antiguas, pero
--    se aplican a todo INSERT/UPDATE nuevo.
do $$
begin
    if not exists (select 1 from pg_constraint where conname = 'usuarios_nombre_min3') then
        alter table public.usuarios
            add constraint usuarios_nombre_min3
            check (char_length(btrim(nombre)) >= 3) not valid;
    end if;

    if not exists (select 1 from pg_constraint where conname = 'usuarios_telefono_formato') then
        alter table public.usuarios
            add constraint usuarios_telefono_formato
            check (telefono is null or telefono ~ '^\+?[0-9 ]+$') not valid;
    end if;

    if not exists (select 1 from pg_constraint where conname = 'usuarios_email_formato') then
        alter table public.usuarios
            add constraint usuarios_email_formato
            check (email ~* '^[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}$') not valid;
    end if;

    if not exists (select 1 from pg_constraint where conname = 'eventos_nombre_min3') then
        alter table public.eventos
            add constraint eventos_nombre_min3
            check (char_length(btrim(nombre)) >= 3) not valid;
    end if;
end
$$;


-- 3. Fecha de inicio futura al crear un evento (o al cambiar su inicio).
--    La app guarda las horas del formulario tal cual (hora de pared), por eso
--    se compara con la hora local de Bolivia. Si cambias EVENTOS_TIMEZONE en el
--    .env, cambia tambien 'America/La_Paz' aqui.
--    Editar un evento sin tocar su inicio (p. ej. ya empezado) sigue permitido,
--    y las operaciones sin sesion (SQL Editor / service role) no se bloquean.
create or replace function public.validar_fecha_evento()
returns trigger
language plpgsql
as $$
declare
    v_ahora timestamptz := (now() at time zone 'America/La_Paz') at time zone 'UTC';
begin
    if auth.uid() is null then
        return new;
    end if;

    if tg_op = 'INSERT' or new.fecha_inicio is distinct from old.fecha_inicio then
        if new.fecha_inicio <= v_ahora then
            raise exception 'La fecha de inicio debe ser posterior a la fecha y hora actuales.';
        end if;
    end if;

    return new;
end;
$$;

drop trigger if exists trg_validar_fecha_evento on public.eventos;
create trigger trg_validar_fecha_evento
    before insert or update of fecha_inicio on public.eventos
    for each row execute function public.validar_fecha_evento();


-- 4. Verificacion rapida (opcional):
--   select conname, convalidated from pg_constraint
--   where conname in ('usuarios_nombre_min3','usuarios_telefono_formato','usuarios_email_formato','eventos_nombre_min3');
