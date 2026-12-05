<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Logos y fotos de cancha guardados en la base de datos, porque el disco del hosting es temporal.
 * La ruta que queda en logo_path / foto_path es "imagen/{id}".
 */
class ImagenGuardada
{
    public static function guardar(UploadedFile $archivo): string
    {
        $id = (string) Str::uuid(); // cambia con cada subida: el navegador no muestra la anterior

        DB::table('imagenes')->insert([
            'id' => $id,
            'mime' => $archivo->getMimeType(),
            'contenido' => base64_encode($archivo->get()),
        ]);

        return 'imagen/' . $id;
    }

    public static function buscar(?string $ruta): ?object
    {
        return $ruta && str_starts_with($ruta, 'imagen/')
            ? DB::table('imagenes')->where('id', substr($ruta, 7))->first()
            : null;
    }

    public static function borrar(?string $ruta): void
    {
        if ($ruta && str_starts_with($ruta, 'imagen/')) {
            DB::table('imagenes')->where('id', substr($ruta, 7))->delete();
        }
    }
}
