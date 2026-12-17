<?php

namespace App\Console\Commands;

use App\Services\Respaldo;
use Illuminate\Console\Command;

class RespaldoRestaurar extends Command
{
    protected $signature = 'respaldo:restaurar {archivo? : Ruta del respaldo; sin ella se usa el más reciente} {--force : No pedir confirmación}';

    protected $description = 'Restaura un respaldo: REEMPLAZA la información actual por la del archivo';

    public function handle(): int
    {
        $archivo = $this->argument('archivo') ?? (Respaldo::listar()[0] ?? null);
        if (! $archivo || ! is_file($archivo)) {
            $this->error('No hay ningún respaldo para restaurar.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Esto reemplaza TODA la información actual por la de {$archivo}. ¿Continuar?")) {
            return self::FAILURE;
        }

        foreach (Respaldo::restaurar($archivo) as $tabla => $filas) {
            $this->line(str_pad($tabla, 30) . $filas);
        }
        $this->info('Respaldo restaurado.');

        return self::SUCCESS;
    }
}
