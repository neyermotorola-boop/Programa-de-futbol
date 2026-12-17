<?php

namespace App\Console\Commands;

use App\Services\Respaldo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Trae una copia de la base de datos REAL (la de Vercel) a este equipo/Docker.
 * Solo LEE de producción. Con --cargar-local además deja esa copia en la base local de Docker.
 */
class RespaldoTraerProduccion extends Command
{
    protected $signature = 'respaldo:traer-produccion {--cargar-local : Además de guardar el archivo, restaurarlo en la base local (Docker)} {--conservar=14}';

    protected $description = 'Descarga un respaldo de la base de datos real (producción) y lo guarda aquí';

    public function handle(): int
    {
        $prod = config('database.connections.produccion');
        if (empty($prod['host']) || empty($prod['database']) || empty($prod['username'])) {
            $this->error('Falta configurar la base real: define PROD_DB_HOST, PROD_DB_DATABASE y PROD_DB_USERNAME (y PROD_DB_PASSWORD) en docker.env.');

            return self::FAILURE;
        }

        $ruta = Respaldo::crear('produccion');
        Respaldo::limpiar((int) $this->option('conservar'));
        $this->info('Copia de producción guardada: ' . $ruta . ' (' . number_format(filesize($ruta) / 1024, 1) . ' KB)');

        if ($this->option('cargar-local')) {
            // Protección: jamás restaurar encima de la base real
            $local = config('database.connections.' . config('database.default'));
            if (($local['host'] ?? null) === $prod['host'] && ($local['database'] ?? null) === $prod['database']) {
                $this->error('La base local es la MISMA que producción: no se restaura para no sobrescribirla.');

                return self::FAILURE;
            }
            Artisan::call('migrate', ['--force' => true]);
            foreach (Respaldo::restaurar($ruta) as $tabla => $filas) {
                $this->line(str_pad($tabla, 30) . $filas);
            }
            $this->info('Copia cargada en la base local de Docker.');
        }

        return self::SUCCESS;
    }
}
