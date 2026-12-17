<?php

namespace App\Console\Commands;

use App\Services\Respaldo;
use Illuminate\Console\Command;

class RespaldoCrear extends Command
{
    protected $signature = 'respaldo:crear {--conservar=14 : Cuántos respaldos guardar (los más viejos se borran)}';

    protected $description = 'Guarda un respaldo completo de la información en storage/app/respaldos';

    public function handle(): int
    {
        $ruta = Respaldo::crear();
        $borrados = Respaldo::limpiar((int) $this->option('conservar'));

        $this->info('Respaldo creado: ' . $ruta . ' (' . number_format(filesize($ruta) / 1024, 1) . ' KB)');
        if ($borrados) {
            $this->line("Se borraron {$borrados} respaldos antiguos.");
        }

        return self::SUCCESS;
    }
}
