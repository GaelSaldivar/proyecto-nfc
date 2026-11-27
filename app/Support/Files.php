<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Almacén de archivos. Claves:
 *   f/<código>/<id>   archivo de un QR (PDF o imagen)
 *   p/<código>/<id>   foto o portada de la tarjeta
 *   m/<código>/<id>   fotos del menú
 *   d/<id>            imagen de un diseño de placa
 *   bk/<id>/<parte>   respaldos comprimidos
 * Los bytes van en el disco «qrfiles» (storage/app/qr) y los datos (tipo, nombre, fecha) en la tabla stored_files.
 */
class Files
{
    public static function disk()
    {
        return Storage::disk('qrfiles');
    }

    private static function path(string $key): string
    {
        if (!preg_match('#^[A-Za-z0-9_./-]{1,200}$#', $key) || str_contains($key, '..')) throw new \InvalidArgumentException('Clave no válida');
        return $key;
    }

    public static function put(string $key, string $bytes, array $meta = []): void
    {
        self::disk()->put(self::path($key), $bytes);
        DB::table('stored_files')->upsert([[
            'key' => $key, 'type' => $meta['type'] ?? null, 'name' => $meta['name'] ?? null,
            'size' => strlen($bytes), 't' => $meta['t'] ?? Util::ms(),
        ]], ['key'], ['type', 'name', 'size', 't']);
    }

    /** Datos del archivo o null si no existe */
    public static function meta(string $key): ?object
    {
        $row = DB::table('stored_files')->where('key', $key)->first();
        if (!$row || !self::disk()->exists(self::path($key))) return null;
        return $row;
    }

    public static function get(string $key): ?string
    {
        try {
            $p = self::path($key);
        } catch (\Throwable) {
            return null;
        }
        return self::disk()->exists($p) ? self::disk()->get($p) : null;
    }

    public static function absolutePath(string $key): ?string
    {
        $p = self::path($key);
        return self::disk()->exists($p) ? self::disk()->path($p) : null;
    }

    public static function delete(?string $key): void
    {
        if (!$key) return;
        try {
            self::disk()->delete(self::path($key));
            DB::table('stored_files')->where('key', $key)->delete();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Archivos cuya clave empieza por $prefix */
    public static function list(string $prefix): array
    {
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $prefix) . '%';
        return DB::table('stored_files')->where('key', 'like', $like)->get()->all();
    }
}
