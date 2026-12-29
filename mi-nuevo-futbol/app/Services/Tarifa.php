<?php

namespace App\Services;

use App\Models\ParqueaderoIngreso;
use App\Models\TipoVehiculo;
use Carbon\Carbon;

/**
 * Cuánto cuesta la estadía de un vehículo según las reglas de su tipo. Es el único lugar donde se calcula:
 * el panel, el cobro, el recibo y las pruebas usan esto.
 *
 * Reglas (todas opcionales salvo la tarifa base):
 *  - Tarifa base: por minuto, o por hora. Por hora, si además tiene precio de minuto se cobran las horas completas
 *    más los minutos sueltos; si no, cada hora o fracción cuenta completa.
 *  - Minutos de gracia: si sale dentro de ellos, no paga.
 *  - Tope diario: lo máximo que se cobra por cada 24 horas de permanencia.
 *  - Noche completa: si el vehículo está dentro TODO el horario nocturno, esa noche se cobra a un valor fijo
 *    y esos minutos no se cobran por tiempo.
 */
class Tarifa
{
    /**
     * @return array{valor: float, minutos: int, desglose: list<string>, notas: list<string>}
     */
    public static function calcular(Carbon $entrada, Carbon $salida, TipoVehiculo $tipo): array
    {
        $zona = ParqueaderoIngreso::ZONA;
        $entrada = $entrada->copy()->timezone($zona);
        $salida = $salida->copy()->timezone($zona);

        $minutos = max(1, (int) ceil($entrada->diffInSeconds($salida, true) / 60));
        $notas = [];
        $desglose = [];

        if ($tipo->gracia_minutos > 0 && $minutos <= $tipo->gracia_minutos) {
            return ['valor' => 0.0, 'minutos' => $minutos, 'desglose' => [], 'notas' => ["Dentro de los {$tipo->gracia_minutos} minutos de gracia"]];
        }

        // Noches completas: minutos que se sacan del cobro por tiempo y valor fijo que se suma
        [$noches, $minutosNoche] = self::noches($entrada, $salida, $tipo);
        $nocheValor = $noches * (float) $tipo->noche_valor;
        if ($noches > 0) {
            $notas[] = $noches . ($noches === 1 ? ' noche completa' : ' noches completas') . ' a $ ' . number_format((float) $tipo->noche_valor, 0, ',', '.');
        }

        $cobrables = max(0, $minutos - $minutosNoche);
        $tiempo = self::costoConTope($cobrables, $tipo, $notas);
        if ($cobrables > 0) {
            $renglones = ParqueaderoIngreso::desglose($cobrables, $tipo->tarifa_tipo ?? 'hora', (float) $tipo->tarifa_valor, $tipo->tarifa_minuto);
            $desglose = array_merge(array_column($renglones, 'texto'), $desglose);
        }

        return ['valor' => round($tiempo + $nocheValor, 2), 'minutos' => $minutos, 'desglose' => $desglose, 'notas' => $notas];
    }

    /** Costo por tiempo de $minutos, sin tope. */
    private static function costo(int $minutos, TipoVehiculo $tipo): float
    {
        return ParqueaderoIngreso::calcularValor($minutos, $tipo->tarifa_tipo ?? 'hora', (float) $tipo->tarifa_valor, $tipo->tarifa_minuto);
    }

    /** Costo por tiempo aplicando el tope a cada bloque de 24 horas. */
    private static function costoConTope(int $minutos, TipoVehiculo $tipo, array &$notas): float
    {
        $tope = (float) $tipo->tope_diario;
        if ($minutos <= 0) {
            return 0.0;
        }
        if ($tope <= 0) {
            return self::costo($minutos, $tipo);
        }

        $dias = intdiv($minutos, 1440);
        $resto = $minutos % 1440;
        $total = 0.0;
        $aplicado = false;

        if ($dias > 0) {
            $completo = self::costo(1440, $tipo);
            $aplicado = $aplicado || $completo > $tope;
            $total += $dias * min($completo, $tope);
        }
        if ($resto > 0) {
            $parcial = self::costo($resto, $tipo);
            $aplicado = $aplicado || $parcial > $tope;
            $total += min($parcial, $tope);
        }
        if ($aplicado) {
            $notas[] = 'Tope diario de $ ' . number_format($tope, 0, ',', '.') . ' aplicado';
        }

        return $total;
    }

    /**
     * Cuántas noches completas pasó dentro y cuántos minutos suman. Una noche es completa si entró antes
     * de que empezara y salió después de que terminó.
     *
     * @return array{0: int, 1: int}
     */
    private static function noches(Carbon $entrada, Carbon $salida, TipoVehiculo $tipo): array
    {
        if (! $tipo->noche_desde || ! $tipo->noche_hasta || (float) $tipo->noche_valor <= 0) {
            return [0, 0];
        }

        [$hd, $md] = array_map('intval', explode(':', $tipo->noche_desde));
        [$hh, $mh] = array_map('intval', explode(':', $tipo->noche_hasta));
        $cruzaMedianoche = ($hh * 60 + $mh) <= ($hd * 60 + $md);

        $noches = 0;
        $minutos = 0;
        for ($dia = $entrada->copy()->startOfDay()->subDay(); $dia->lte($salida->copy()->startOfDay()); $dia->addDay()) {
            $inicio = $dia->copy()->setTime($hd, $md);
            $fin = $dia->copy()->setTime($hh, $mh);
            if ($cruzaMedianoche) {
                $fin->addDay();
            }
            if ($entrada->lte($inicio) && $salida->gte($fin)) {
                $noches++;
                $minutos += (int) $inicio->diffInMinutes($fin);
            }
        }

        return [$noches, $minutos];
    }
}
