<?php

namespace Tests\Unit;

use App\Models\TipoVehiculo;
use App\Services\Tarifa;
use Carbon\Carbon;
use Tests\TestCase;

/** Cálculo de la estadía: tarifa base, minutos de gracia, tope diario y noche completa. */
class TarifaTest extends TestCase
{
    private function tipo(array $reglas = []): TipoVehiculo
    {
        return new TipoVehiculo($reglas + ['nombre' => 'Carro', 'tarifa_tipo' => 'hora', 'tarifa_valor' => 3000]);
    }

    private function cobro(string $entrada, string $salida, TipoVehiculo $tipo): array
    {
        return Tarifa::calcular(Carbon::parse($entrada, 'America/Bogota'), Carbon::parse($salida, 'America/Bogota'), $tipo);
    }

    public function test_tarifa_base_por_hora_con_fraccion_completa(): void
    {
        $this->assertSame(3000.0, $this->cobro('2026-11-10 10:00', '2026-11-10 10:01', $this->tipo())['valor']);
        $this->assertSame(3000.0, $this->cobro('2026-11-10 10:00', '2026-11-10 11:00', $this->tipo())['valor']);
        $this->assertSame(6000.0, $this->cobro('2026-11-10 10:00', '2026-11-10 11:01', $this->tipo())['valor']);
        $this->assertSame(135, $this->cobro('2026-11-10 10:00', '2026-11-10 12:15', $this->tipo())['minutos']);
    }

    public function test_tarifa_base_por_minuto(): void
    {
        $moto = $this->tipo(['tarifa_tipo' => 'minuto', 'tarifa_valor' => 50]);

        $this->assertSame(2000.0, $this->cobro('2026-11-10 10:00', '2026-11-10 10:40', $moto)['valor']);
    }

    public function test_un_vehiculo_que_acaba_de_entrar_cuenta_al_menos_un_minuto(): void
    {
        $r = $this->cobro('2026-11-10 10:00:00', '2026-11-10 10:00:00', $this->tipo());

        $this->assertSame(1, $r['minutos']);
        $this->assertSame(3000.0, $r['valor']);
    }

    // ---- Gracia ----

    public function test_dentro_de_los_minutos_de_gracia_no_se_cobra(): void
    {
        $t = $this->tipo(['gracia_minutos' => 10]);

        $this->assertSame(0.0, $this->cobro('2026-11-10 10:00', '2026-11-10 10:08', $t)['valor']);
        $this->assertSame(0.0, $this->cobro('2026-11-10 10:00', '2026-11-10 10:10', $t)['valor']);
        $this->assertSame(3000.0, $this->cobro('2026-11-10 10:00', '2026-11-10 10:11', $t)['valor'], 'pasada la gracia se cobra completo');
        $this->assertStringContainsString('gracia', $this->cobro('2026-11-10 10:00', '2026-11-10 10:05', $t)['notas'][0]);
    }

    // ---- Tope diario ----

    public function test_el_tope_diario_limita_el_cobro_de_cada_24_horas(): void
    {
        $t = $this->tipo(['tope_diario' => 20000]);

        $this->assertSame(9000.0, $this->cobro('2026-11-10 10:00', '2026-11-10 13:00', $t)['valor'], 'si no llega al tope, cobra normal');
        $r = $this->cobro('2026-11-10 08:00', '2026-11-11 08:00', $t);   // 24 h = 72.000 sin tope
        $this->assertSame(20000.0, $r['valor']);
        $this->assertStringContainsString('Tope diario', implode(' ', $r['notas']));
        $this->assertSame(23000.0, $this->cobro('2026-11-10 08:00', '2026-11-11 09:00', $t)['valor'], '25 h = un día topado + 1 hora');
        $this->assertSame(38000.0, $this->cobro('2026-11-10 08:00', '2026-11-11 14:00', $t)['valor'], '30 h = un día topado + 6 h (18.000)');
    }

    public function test_el_tope_tambien_aplica_a_la_tarifa_por_minuto(): void
    {
        $moto = $this->tipo(['tarifa_tipo' => 'minuto', 'tarifa_valor' => 50, 'tope_diario' => 2000]);

        $this->assertSame(2000.0, $this->cobro('2026-11-10 10:00', '2026-11-10 11:00', $moto)['valor']);
    }

    // ---- Noche completa ----

    private function conNoche(array $extra = []): TipoVehiculo
    {
        return $this->tipo(['noche_desde' => '20:00', 'noche_hasta' => '06:00', 'noche_valor' => 8000] + $extra);
    }

    public function test_una_noche_completa_se_cobra_a_valor_fijo_y_esas_horas_no_suman(): void
    {
        // 18:00 → 08:00 = 14 h. La noche (20:00-06:00 = 10 h) va a 8.000; quedan 4 h × 3.000
        $r = $this->cobro('2026-11-10 18:00', '2026-11-11 08:00', $this->conNoche());

        $this->assertSame(20000.0, $r['valor']);
        $this->assertStringContainsString('1 noche completa', implode(' ', $r['notas']));
    }

    public function test_si_no_pasa_toda_la_noche_se_cobra_solo_por_tiempo(): void
    {
        // Entró a las 21:00: ya empezada la noche, no cuenta como noche completa
        $this->assertSame(33000.0, $this->cobro('2026-11-10 21:00', '2026-11-11 08:00', $this->conNoche())['valor']);   // 11 h
        // Salió antes de que terminara la noche
        $this->assertSame(27000.0, $this->cobro('2026-11-10 18:00', '2026-11-11 03:00', $this->conNoche())['valor']);   // 9 h
    }

    public function test_dos_noches_completas(): void
    {
        // 18:00 del 10 → 08:00 del 12 = 38 h; 2 noches (20 h) → 2 × 8.000 + 18 h × 3.000
        $this->assertSame(70000.0, $this->cobro('2026-11-10 18:00', '2026-11-12 08:00', $this->conNoche())['valor']);
    }

    public function test_el_tope_aplica_al_tiempo_y_no_a_la_noche(): void
    {
        $r = $this->cobro('2026-11-10 18:00', '2026-11-11 08:00', $this->conNoche(['tope_diario' => 10000]));

        $this->assertSame(18000.0, $r['valor']);   // 4 h = 12.000 → tope 10.000, + noche 8.000
    }

    public function test_sin_valor_de_noche_la_regla_no_aplica(): void
    {
        $t = $this->tipo(['noche_desde' => '20:00', 'noche_hasta' => '06:00', 'noche_valor' => null]);

        $this->assertSame(42000.0, $this->cobro('2026-11-10 18:00', '2026-11-11 08:00', $t)['valor']);   // 14 h
    }

    public function test_texto_de_las_reglas(): void
    {
        $this->assertSame('', $this->tipo()->textoReglas());
        $texto = $this->conNoche(['gracia_minutos' => 10, 'tope_diario' => 20000, 'cupo' => 30])->textoReglas();

        $this->assertStringContainsString('10 min de gracia', $texto);
        $this->assertStringContainsString('tope $ 20.000 por día', $texto);
        $this->assertStringContainsString('noche $ 8.000', $texto);
        $this->assertStringContainsString('cupo 30', $texto);
    }

    public function test_hora_mas_minutos_extra(): void
    {
        $tipo = $this->tipo(['tarifa_valor' => 2000, 'tarifa_minuto' => 100]);
        $a = fn (string $salida) => $this->cobro('2026-11-10 10:00', "2026-11-10 {$salida}", $tipo);

        $this->assertSame(1500.0, $a('10:15')['valor']); // antes de la hora se cobra por minuto
        $this->assertSame(['15 min × $ 100 = $ 1.500'], $a('10:15')['desglose']);
        $this->assertSame(2000.0, $a('10:45')['valor']); // sin pasar de lo que vale la hora
        $this->assertSame(2000.0, $a('11:00')['valor']);
        $this->assertSame(3200.0, $a('11:12')['valor']);
        $this->assertSame(['1 h × $ 2.000 = $ 2.000', '12 min × $ 100 = $ 1.200'], $a('11:12')['desglose']);
        $this->assertSame(4000.0, $a('11:45')['valor']); // los minutos sueltos no pasan de una hora
        $this->assertSame(4000.0, $a('12:00')['valor']);
        $this->assertSame(4100.0, $a('12:01')['valor']);
    }
}
