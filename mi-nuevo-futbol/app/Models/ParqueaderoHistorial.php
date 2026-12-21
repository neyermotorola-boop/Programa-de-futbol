<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Throwable;

/** Una línea del registro de actividad de un parqueadero: quién, cuándo y qué hizo. */
class ParqueaderoHistorial extends Model
{
    protected $table = 'parqueadero_historial';

    public $timestamps = false;

    protected $fillable = ['user_id', 'actor_id', 'accion', 'placa', 'detalle', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** Acciones que se registran y el nombre con que las ve el dueño. */
    public const ACCIONES = [
        'ingreso' => 'Ingreso',
        'salida' => 'Salida y cobro',
        'anulacion' => 'Ingreso anulado',
        'tarifa' => 'Tarifas y tipos',
        'mensualidad' => 'Mensualidades',
        'equipo' => 'Equipo',
        'correccion' => 'Correcciones',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Anota una acción del usuario que tiene la sesión abierta. Nunca interrumpe lo que se estaba haciendo:
     * si no se puede anotar, se registra el error y el cobro o el ingreso siguen adelante.
     */
    public static function registrar(User $parqueadero, string $accion, string $detalle, ?string $placa = null): void
    {
        try {
            self::create([
                'user_id' => $parqueadero->id,
                'actor_id' => Auth::id(),
                'accion' => $accion,
                'placa' => $placa,
                'detalle' => mb_substr($detalle, 0, 255),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function fechaLocal(): \Carbon\Carbon
    {
        return $this->created_at->copy()->timezone(ParqueaderoIngreso::ZONA);
    }
}
