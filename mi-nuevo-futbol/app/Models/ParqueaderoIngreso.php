<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParqueaderoIngreso extends Model
{
    protected $table = 'parqueadero_ingresos';

    protected $fillable = [
        'user_id', 'tipo_id', 'mensualidad_id', 'vehiculo', 'placa', 'registrado_por', 'cobrado_por', 'entrada', 'salida', 'minutos', 'tarifa_tipo', 'tarifa_valor', 'valor_cobrado',
        'valor_calculado', 'descuento', 'motivo_descuento', 'metodo_pago', 'tarifa_minuto', 'detalle_cobro',
    ];

    /** Zona horaria en que se muestran las horas de entrada y salida. */
    public const ZONA = 'America/Bogota';

    protected function casts(): array
    {
        return [
            'entrada' => 'datetime',
            'salida' => 'datetime',
            'tarifa_valor' => 'float',
            'valor_cobrado' => 'float',
            'valor_calculado' => 'float',
            'descuento' => 'float',
            'tarifa_minuto' => 'float',
            'detalle_cobro' => 'array',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Quién anotó el ingreso (dueño u operador). */
    public function registrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    /** Quién cobró la salida (dueño u operador). */
    public function cobrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cobrado_por');
    }

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoVehiculo::class, 'tipo_id');
    }

    /** Placa sin espacios ni guiones y en mayúsculas, para que "abc 123" y "ABC-123" sean la misma. */
    public static function normalizarPlaca(string $placa): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $placa));
    }

    /**
     * Minutos que lleva (o llevó) el carro. Mínimo 1: un carro que entró cuenta al menos un minuto.
     */
    public function minutosTranscurridos(?Carbon $hasta = null): int
    {
        $fin = $this->salida ?? $hasta ?? now();

        return max(1, (int) ceil($this->entrada->diffInSeconds($fin, true) / 60));
    }

    /**
     * Cuánto se cobra por $minutos con una tarifa dada.
     * 'minuto': minutos exactos × valor.
     * 'hora' sin precio de minuto: cada hora o fracción cuenta como hora completa.
     * 'hora' con precio de minuto: horas completas + minutos sueltos. La primera hora se cobra completa y los
     * minutos sueltos nunca valen más que una hora.
     */
    public static function calcularValor(int $minutos, string $tipo, float $valor, ?float $valorMinuto = null): float
    {
        return round(array_sum(array_column(self::desglose($minutos, $tipo, $valor, $valorMinuto), 'valor')), 2);
    }

    /**
     * La cuenta de calcularValor() renglón por renglón.
     *
     * @return list<array{texto: string, valor: float}>
     */
    public static function desglose(int $minutos, string $tipo, float $valor, ?float $valorMinuto = null): array
    {
        $dinero = fn ($v) => '$ ' . number_format((float) $v, 0, ',', '.');
        $renglon = fn (string $texto, float $v) => ['texto' => "{$texto} = {$dinero($v)}", 'valor' => $v];

        if ($tipo === 'minuto') {
            return [$renglon("{$minutos} min × {$dinero($valor)}", $minutos * $valor)];
        }

        if (! $valorMinuto) {
            $horas = (int) ceil($minutos / 60);

            return [$renglon("{$horas} h × {$dinero($valor)}", $horas * $valor)];
        }

        $horas = max(1, intdiv($minutos, 60));
        $sueltos = $minutos > 60 ? $minutos % 60 : 0;
        $renglones = [$renglon("{$horas} h × {$dinero($valor)}", $horas * $valor)];

        if ($sueltos > 0) {
            $porMinutos = $sueltos * $valorMinuto;
            $renglones[] = $porMinutos > $valor
                ? $renglon("{$sueltos} min (máximo el valor de una hora)", $valor)
                : $renglon("{$sueltos} min × {$dinero($valorMinuto)}", $porMinutos);
        }

        return $renglones;
    }

    /** La tarifa con que se cobró (o se cobra), tal como quedó guardada al salir. */
    public function textoTarifaCobrada(): string
    {
        if ($this->tarifa_tipo === 'mensualidad') {
            return 'Mensualidad vigente';
        }

        return TipoVehiculo::describirTarifa((string) $this->tarifa_tipo, (float) $this->tarifa_valor, $this->tarifa_minuto);
    }

    public function scopeDentro($query)
    {
        return $query->whereNull('salida');
    }

    public function entradaLocal(): Carbon
    {
        return $this->entrada->copy()->timezone(self::ZONA);
    }

    public function salidaLocal(): ?Carbon
    {
        return $this->salida?->copy()->timezone(self::ZONA);
    }

    /** "2 h 15 min" a partir de minutos. */
    public static function textoDuracion(int $minutos): string
    {
        $h = intdiv($minutos, 60);
        $m = $minutos % 60;

        return trim(($h ? $h . ' h ' : '') . ($m || ! $h ? $m . ' min' : ''));
    }
}
