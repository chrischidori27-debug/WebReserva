<?php

namespace App\Support;

use App\Services\SupabaseService;
use Carbon\Carbon;

/** Utilidades de presentación compartidas por las vistas (fechas en español, iniciales, montos). */
class Formato
{
    /** "Camila Torres" => "CT". */
    public static function iniciales(?string $nombre): string
    {
        $partes = preg_split('/\s+/', trim((string) $nombre), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letras = '';

        foreach (array_slice($partes, 0, 2) as $parte) {
            $letras .= mb_strtoupper(mb_substr($parte, 0, 1));
        }

        return $letras !== '' ? $letras : '?';
    }

    /** "Sáb 12 dic 2026". */
    public static function fecha(?string $fecha): string
    {
        return $fecha ? ucfirst(Carbon::parse($fecha)->locale('es')->translatedFormat('D j M Y')) : '';
    }

    /** "Sáb 12 dic 2026 · 20:00". */
    public static function fechaHora(?string $fecha): string
    {
        return $fecha ? self::fecha($fecha) . ' · ' . Carbon::parse($fecha)->format('H:i') : '';
    }

    /** "12 dic 2026". */
    public static function fechaCorta(?string $fecha): string
    {
        return $fecha ? Carbon::parse($fecha)->locale('es')->translatedFormat('j M Y') : '';
    }

    public static function hace(?string $fecha): string
    {
        return $fecha ? Carbon::parse($fecha)->locale('es')->diffForHumans() : '';
    }

    public static function bs(float|int|string|null $monto): string
    {
        return 'Bs ' . number_format((float) $monto, 2);
    }

    /** Rol de la base de datos => etiqueta de la interfaz (cliente y organizador son un único rol "usuario"). */
    public static function rol(?string $rol): string
    {
        return ucfirst(SupabaseService::rolSimplificado($rol) ?? 'usuario');
    }
}
