<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TipoVehiculo extends Model
{
    protected $table = 'parqueadero_tipos';

    protected $fillable = ['user_id', 'nombre', 'tarifa_tipo', 'tarifa_valor', 'tarifa_minuto', 'orden', 'gracia_minutos', 'tope_diario', 'noche_desde', 'noche_hasta', 'noche_valor', 'cupo'];

    /** Tipos con los que arranca cada parqueadero nuevo; luego el cliente los edita o agrega más. */
    public const INICIALES = ['Carro', 'Moto', 'Cicla'];

    protected function casts(): array
    {
        return ['tarifa_valor' => 'float', 'tarifa_minuto' => 'float', 'tope_diario' => 'float', 'noche_valor' => 'float', 'gracia_minutos' => 'integer', 'cupo' => 'integer'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function ingresos(): HasMany
    {
        return $this->hasMany(ParqueaderoIngreso::class, 'tipo_id');
    }

    /** Crea Carro, Moto y Cicla (sin tarifa todavía) para un parqueadero nuevo. */
    public static function crearIniciales(User $negocio): void
    {
        foreach (self::INICIALES as $i => $nombre) {
            self::create(['user_id' => $negocio->id, 'nombre' => $nombre, 'orden' => $i + 1]);
        }
    }

    /** Ícono según el nombre: moto, bicicleta o, por defecto, carro. */
    public function icono(): string
    {
        return self::iconoPara($this->nombre);
    }

    public static function iconoPara(?string $nombre): string
    {
        $n = mb_strtolower((string) $nombre);

        return match (true) {
            str_contains($n, 'moto') => 'moto',
            str_contains($n, 'cicla'), str_contains($n, 'bici') => 'bike',
            default => 'car',
        };
    }

    /** Reglas extra de la tarifa, en una frase corta; vacío si no tiene ninguna. */
    public function textoReglas(): string
    {
        $dinero = fn ($v) => '$ ' . number_format((float) $v, 0, ',', '.');

        return implode(' · ', array_filter([
            $this->gracia_minutos > 0 ? "{$this->gracia_minutos} min de gracia" : null,
            $this->tope_diario > 0 ? 'tope ' . $dinero($this->tope_diario) . ' por día' : null,
            $this->noche_valor > 0 && $this->noche_desde && $this->noche_hasta ? 'noche ' . $dinero($this->noche_valor) . " ({$this->noche_desde} a {$this->noche_hasta})" : null,
            $this->cupo ? "cupo {$this->cupo}" : null,
        ]));
    }

    public function textoTarifa(): string
    {
        return self::describirTarifa((string) ($this->tarifa_tipo ?? 'hora'), (float) $this->tarifa_valor, $this->tarifa_minuto);
    }

    /** "$ 2.000 por hora + $ 100 por minuto extra". */
    public static function describirTarifa(string $tipo, float $valor, ?float $valorMinuto = null): string
    {
        $dinero = fn ($v) => '$ ' . number_format((float) $v, 0, ',', '.');

        if ($tipo === 'minuto') {
            return $dinero($valor) . ' por minuto';
        }

        return $dinero($valor) . ' por hora' . ($valorMinuto ? ' + ' . $dinero($valorMinuto) . ' por minuto extra' : '');
    }
}
