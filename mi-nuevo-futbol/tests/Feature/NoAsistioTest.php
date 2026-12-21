<?php

namespace Tests\Feature;

use App\Models\Cancha;
use App\Models\Reserva;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Canchas: toda reserva confirmada cuenta como asistida, salvo que el dueño marque que el cliente no llegó. */
class NoAsistioTest extends TestCase
{
    use RefreshDatabase;

    private User $dueno;
    private Cancha $cancha;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-10 15:00:00', 'America/Bogota'));

        $this->dueno = User::create([
            'name' => 'Canchas', 'email' => 'c@prueba.com', 'password' => 'secreto123', 'slug' => 'canchas',
            'tipo_negocio' => 'canchas', 'hora_apertura' => '06:00', 'hora_cierre' => '23:00', 'max_horas_por_reserva' => 4, 'activo' => true,
        ]);
        $this->cancha = Cancha::create(['user_id' => $this->dueno->id, 'nombre' => 'Cancha 1', 'activa' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reserva(string $fecha, string $hora, array $extra = [], ?User $de = null): Reserva
    {
        $de ??= $this->dueno;

        return Reserva::create($extra + [
            'user_id' => $de->id, 'cancha_id' => $this->cancha->id, 'nombre_cliente' => 'Pedro', 'telefono' => '3001234567',
            'fecha' => $fecha, 'hora_inicio' => $hora . ':00', 'hora_fin' => sprintf('%02d:00:00', (int) $hora + 1),
            'duracion_horas' => 1, 'precio' => 80000, 'estado' => 'confirmada',
        ]);
    }

    public function test_por_defecto_cuenta_como_que_asistio(): void
    {
        $this->assertFalse($this->reserva('2026-11-10', '10:00')->fresh()->no_asistio);
    }

    public function test_se_marca_y_se_deshace_la_falta(): void
    {
        $r = $this->reserva('2026-11-10', '10:00');

        $this->actingAs($this->dueno)->post("/admin/reservas/{$r->id}/asistencia")->assertSessionHasNoErrors();
        $this->assertTrue($r->fresh()->no_asistio);

        $this->actingAs($this->dueno)->post("/admin/reservas/{$r->id}/asistencia");
        $this->assertFalse($r->fresh()->no_asistio);
    }

    public function test_no_se_puede_marcar_antes_de_que_empiece_la_reserva(): void
    {
        $r = $this->reserva('2026-11-10', '18:00');

        $this->actingAs($this->dueno)->post("/admin/reservas/{$r->id}/asistencia")->assertSessionHasErrors('reserva');
        $this->assertFalse($r->fresh()->no_asistio);
    }

    public function test_solo_aplica_a_reservas_confirmadas(): void
    {
        $r = $this->reserva('2026-11-10', '10:00', ['estado' => 'pendiente']);

        $this->actingAs($this->dueno)->post("/admin/reservas/{$r->id}/asistencia")->assertSessionHasErrors('reserva');
        $this->assertFalse($r->fresh()->no_asistio);
    }

    public function test_otro_negocio_no_puede_marcar_la_falta(): void
    {
        $otro = User::create([
            'name' => 'Otro', 'email' => 'o@prueba.com', 'password' => 'secreto123', 'slug' => 'otro',
            'tipo_negocio' => 'canchas', 'hora_apertura' => '06:00', 'hora_cierre' => '23:00', 'max_horas_por_reserva' => 4, 'activo' => true,
        ]);
        $r = $this->reserva('2026-11-10', '10:00');

        $this->actingAs($otro)->post("/admin/reservas/{$r->id}/asistencia")->assertForbidden();
        $this->assertFalse($r->fresh()->no_asistio);
    }

    public function test_el_panel_ofrece_el_boton_solo_cuando_la_reserva_ya_empezo(): void
    {
        $this->reserva('2026-11-10', '10:00');
        $this->reserva('2026-11-10', '19:00', ['nombre_cliente' => 'Luis']);

        $html = $this->actingAs($this->dueno)->get('/admin/reservas?fecha=2026-11-10')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '/asistencia'));
    }

    public function test_quien_no_asistio_no_suma_a_los_ingresos(): void
    {
        $this->reserva('2026-11-09', '09:00');
        $this->reserva('2026-11-09', '10:00', ['no_asistio' => true]);

        $this->actingAs($this->dueno)->get('/admin/dashboard?rango=mes')
            ->assertOk()->assertViewHas('ingresos', 80000.0)->assertViewHas('conf', 2)->assertViewHas('noAsistio', 1);
    }
}
