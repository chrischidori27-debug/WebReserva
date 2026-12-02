<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Resuelve la imagen que se muestra en un evento.
 *
 * Prioridad: foto propia del evento (tabla fotos_evento) > imagen de su categoría > ninguna.
 * Las imágenes de categoría viven en public/img/categorias/{categoria}.jpg, por ejemplo
 * deportes.jpg o conferencias.jpg (también se aceptan .jpeg, .png y .webp).
 */
class ImagenCategoria
{
    private const EXTENSIONES = ['jpg', 'jpeg', 'png', 'webp'];

    public static function paraEvento(array $evento): ?string
    {
        $foto = collect($evento['fotos_evento'] ?? [])->sortBy('orden')->first();

        return self::urlSegura($foto['url'] ?? null)
            ?? self::url($evento['tipos_evento']['nombre'] ?? null);
    }

    public static function url(?string $categoria): ?string
    {
        if (!$categoria) {
            return null;
        }

        $nombre = Str::slug($categoria);

        foreach (self::EXTENSIONES as $extension) {
            $ruta = "img/categorias/{$nombre}.{$extension}";

            if (is_file(public_path($ruta))) {
                // El parámetro v evita que el navegador muestre una imagen vieja al reemplazar el archivo.
                return asset($ruta) . '?v=' . filemtime(public_path($ruta));
            }
        }

        return null;
    }

    /** La URL se usa dentro de un estilo CSS: solo http(s) y sin caracteres que rompan el atributo. */
    private static function urlSegura(?string $url): ?string
    {
        return $url && preg_match('#^https?://[^\s\'"()<>\\\\]+$#i', $url) ? $url : null;
    }
}
