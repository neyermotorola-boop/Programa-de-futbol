<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Respaldo completo de la información: reservas, negocios, canchas, parqueadero, logos, etc.
 * Se guarda en un solo archivo comprimido (.json.gz), independiente del motor de base de datos
 * (sirve igual para MySQL o SQLite), que se puede descargar, guardar aparte y restaurar.
 */
class Respaldo
{
    /** Tablas temporales que no son información del negocio. */
    private const IGNORAR = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations', 'password_reset_tokens'];

    public static function carpeta(): string
    {
        return storage_path('app/respaldos');
    }

    /** Crea un respaldo nuevo y devuelve la ruta del archivo. */
    public static function crear(): string
    {
        if (! is_dir(self::carpeta())) {
            mkdir(self::carpeta(), 0775, true);
        }

        $ruta = self::carpeta() . '/respaldo-' . now()->format('Ymd-His') . '.json.gz';
        $gz = gzopen($ruta . '.tmp', 'wb6');
        if (! $gz) {
            throw new RuntimeException('No se pudo crear el archivo de respaldo.');
        }

        try {
            $tablas = self::tablas();
            gzwrite($gz, json_encode(['meta' => ['fecha' => now()->toIso8601String(), 'tablas' => $tablas]]) . "\n");

            foreach ($tablas as $tabla) {
                foreach (DB::table($tabla)->cursor() as $fila) {
                    gzwrite($gz, json_encode(['t' => $tabla, 'r' => $fila], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
                }
            }
        } finally {
            gzclose($gz);
        }

        rename($ruta . '.tmp', $ruta);

        return $ruta;
    }

    /**
     * Restaura un respaldo: reemplaza el contenido de las tablas que trae el archivo.
     * La estructura (migraciones) debe estar al día: `php artisan migrate` antes de restaurar.
     *
     * @return array<string,int> filas restauradas por tabla
     */
    public static function restaurar(string $ruta): array
    {
        $gz = @gzopen($ruta, 'rb');
        if (! $gz) {
            throw new RuntimeException("No se pudo abrir el respaldo: {$ruta}");
        }

        $cabecera = json_decode((string) gzgets($gz), true);
        if (! isset($cabecera['meta']['tablas'])) {
            gzclose($gz);
            throw new RuntimeException('El archivo no es un respaldo válido.');
        }

        $conteo = [];
        $columnas = [];

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($gz, $cabecera, &$conteo, &$columnas) {
                // SQLite: las llaves foráneas se revisan al terminar, no fila por fila (el orden de las tablas no importa)
                if (DB::getDriverName() === 'sqlite') {
                    DB::statement('PRAGMA defer_foreign_keys = ON');
                }

                foreach ($cabecera['meta']['tablas'] as $tabla) {
                    if (Schema::hasTable($tabla)) {
                        DB::table($tabla)->delete();
                        $columnas[$tabla] = array_flip(Schema::getColumnListing($tabla));
                        $conteo[$tabla] = 0;
                    }
                }

                while (($linea = gzgets($gz)) !== false) {
                    $dato = json_decode($linea, true);
                    if (! is_array($dato) || ! isset($columnas[$dato['t']])) {
                        continue;
                    }
                    // Solo las columnas que existen hoy: un respaldo viejo sigue funcionando tras una actualización
                    DB::table($dato['t'])->insert(array_intersect_key($dato['r'], $columnas[$dato['t']]));
                    $conteo[$dato['t']]++;
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
            gzclose($gz);
        }

        return $conteo;
    }

    /** Respaldos guardados, del más reciente al más antiguo. */
    public static function listar(): array
    {
        $archivos = glob(self::carpeta() . '/respaldo-*.json.gz') ?: [];
        rsort($archivos);

        return $archivos;
    }

    /** Borra los respaldos más viejos y deja solo los últimos $conservar. */
    public static function limpiar(int $conservar): int
    {
        $borrados = 0;
        foreach (array_slice(self::listar(), max(1, $conservar)) as $archivo) {
            if (@unlink($archivo)) {
                $borrados++;
            }
        }

        return $borrados;
    }

    private static function tablas(): array
    {
        return collect(Schema::getTables())->pluck('name')
            ->reject(fn ($t) => in_array($t, self::IGNORAR, true) || str_starts_with($t, 'sqlite_'))
            ->values()->all();
    }
}
