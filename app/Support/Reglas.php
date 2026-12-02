<?php

namespace App\Support;

use Carbon\Carbon;
use Closure;

/**
 * Reglas de validación compartidas (registro, perfil, eventos) para no repetir
 * las mismas expresiones en cada controlador.
 */
class Reglas
{
    /** texto@dominio.tld: exige "@" y al menos un "." en el dominio, con texto a ambos lados. */
    public const REGEX_CORREO = '/^[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}$/';

    /** Solo números, espacios y el signo "+" (únicamente al inicio). */
    public const REGEX_TELEFONO = '/^\+?[0-9 ]+$/';

    public const NOMBRE_MIN = 3;

    /** Nombre de persona o de evento: mínimo 3 caracteres (Laravel ya recorta los espacios sobrantes). */
    public static function nombre(int $max = 255): array
    {
        return ['required', 'string', 'min:' . self::NOMBRE_MIN, 'max:' . $max];
    }

    public static function correo(): array
    {
        return ['required', 'string', 'max:254', 'regex:' . self::REGEX_CORREO];
    }

    public static function telefono(bool $requerido = true): array
    {
        return [
            $requerido ? 'required' : 'nullable',
            'string',
            'max:25',
            'regex:' . self::REGEX_TELEFONO,
            function (string $atributo, mixed $valor, Closure $fallar) {
                $digitos = preg_match_all('/\d/', (string) $valor);
                if ($digitos < 7 || $digitos > 15) {
                    $fallar('El teléfono debe tener entre 7 y 15 dígitos.');
                }
            },
        ];
    }

    /** Mensajes en español para las reglas anteriores (se combinan con los de cada formulario). */
    public static function mensajes(): array
    {
        return [
            'nombre.required' => 'Ingresa un nombre.',
            'nombre.min' => 'El nombre debe tener al menos ' . self::NOMBRE_MIN . ' caracteres.',
            'correo.required' => 'Ingresa tu correo electrónico.',
            'correo.regex' => 'Ingresa un correo válido con el formato nombre@dominio.com.',
            'correo.max' => 'El correo es demasiado largo.',
            'telefono.required' => 'Ingresa un teléfono de contacto.',
            'telefono.regex' => 'El teléfono solo puede contener números, espacios y el signo + (al inicio).',
            'telefono.max' => 'El teléfono es demasiado largo.',
        ];
    }

    /**
     * Hora actual en la zona de los eventos (config app.zona_eventos). La app guarda y muestra
     * las horas del formulario tal cual, así que se comparan contra la hora local, no contra UTC.
     */
    public static function ahoraEventos(): Carbon
    {
        return Carbon::now(config('app.zona_eventos', 'America/La_Paz'));
    }

    /** Ahora como cadena comparable con las fechas guardadas (para filtros de PostgREST). */
    public static function ahoraParaConsulta(): string
    {
        return self::ahoraEventos()->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * El inicio del evento debe ser posterior a la fecha y hora actuales.
     * Al editar, si el inicio no cambió se permite (para poder corregir eventos ya empezados).
     */
    public static function fechaFutura(?string $inicioOriginal = null): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($inicioOriginal) {
            try {
                $inicio = Carbon::parse((string) $valor, 'UTC');
            } catch (\Throwable) {
                return; // la regla "date" ya informa del formato
            }

            if ($inicioOriginal !== null
                && $inicio->format('Y-m-d H:i') === Carbon::parse($inicioOriginal, 'UTC')->format('Y-m-d H:i')) {
                return;
            }

            $ahora = Carbon::parse(self::ahoraEventos()->format('Y-m-d H:i:s'), 'UTC');
            if ($inicio->lte($ahora)) {
                $fallar('La fecha de inicio debe ser posterior a la fecha y hora actuales.');
            }
        };
    }

    /** Valor para el atributo min de un input datetime-local (hora actual redondeada al minuto). */
    public static function minimoDatetimeLocal(): string
    {
        return self::ahoraEventos()->format('Y-m-d\TH:i');
    }
}
