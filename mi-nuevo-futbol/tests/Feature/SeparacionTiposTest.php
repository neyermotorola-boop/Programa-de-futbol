<?php

namespace Tests\Feature;

use App\Models\Cancha;
use App\Models\Reserva;
use App\Models\Servicio;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Canchas y salón comparten las pantallas del día, pero cada acción y cada consulta pública es de un solo tipo. */
class SeparacionTiposTest extends TestCase
{
    use RefreshDatabase;

    private User $canchas;
    private User $salon;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-10 08:00:00', 'America/Bogota'));

        $this->canchas = $this->negocio('canchas');
        $this->salon = $this->negocio('salon');
        Cancha::create(['user_id' => $this->canchas->id, 'nombre' => 'Cancha 1', 'activa' => true]);
        Cancha::create(['user_id' => $this->salon->id, 'nombre' => 'Ana', 'activa' => true]);
        Servicio::create(['user_id' => $this->salon->id, 'nombre' => 'Manicure', 'duracion_minutos' => 60, 'activo' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function negocio(string $tipo): User
    {
        return User::create([
            'name' => "Negocio $tipo", 'email' => "$tipo@prueba.com", 'password' => 'secreto123', 'slug' => $tipo, 'tipo_negocio' => $tipo,
            'hora_apertura' => '06:00', 'hora_cierre' => '23:00', 'max_horas_por_reserva' => 4, 'activo' => true,
        ]);
    }

    public function test_acciones_solo_de_canchas_mandan_al_salon_a_su_panel(): void
    {
        $reserva = Reserva::create([
            'user_id' => $this->salon->id, 'cancha_id' => $this->salon->canchas()->first()->id, 'nombre_cliente' => 'X', 'telefono' => '3000000000',
            'fecha' => '2026-11-09', 'hora_inicio' => '10:00:00', 'hora_fin' => '11:00:00', 'duracion_horas' => 1, 'estado' => 'confirmada',
        ]);

        $this->actingAs($this->salon)->post('/admin/reservas', [])->assertRedirect(route('reservas.admin'));
        $this->post("/admin/reservas/{$reserva->id}/asistencia")->assertRedirect(route('reservas.admin'));
        $this->post('/admin/configuracion/categorias', ['tipo' => 'deporte', 'nombre' => 'Tenis', 'base' => 'futbol'])->assertRedirect(route('reservas.admin'));

        $this->assertFalse($reserva->fresh()->no_asistio);
    }

    public function test_acciones_solo_de_salon_mandan_a_canchas_a_su_panel(): void
    {
        $this->actingAs($this->canchas)->post('/admin/configuracion/servicios', ['nombre' => 'Corte', 'duracion_minutos' => 30])->assertRedirect(route('reservas.admin'));

        $this->assertSame(0, Servicio::where('user_id', $this->canchas->id)->count());
    }

    public function test_cada_tipo_si_puede_hacer_lo_suyo(): void
    {
        $this->actingAs($this->salon)->post('/admin/configuracion/servicios', ['nombre' => 'Pedicure', 'duracion_minutos' => 45, 'precio' => 30000])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Servicio::where('user_id', $this->salon->id)->where('nombre', 'Pedicure')->count());

        $this->actingAs($this->canchas)->post('/admin/reservas', [
            'nombre_cliente' => 'Cliente', 'telefono' => '3001234567', 'cancha_id' => $this->canchas->canchas()->first()->id,
            'fecha' => '2026-11-12', 'hora_inicio' => '10:00', 'duracion_horas' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, Reserva::where('user_id', $this->canchas->id)->count());
    }

    public function test_el_parqueadero_no_entra_a_ninguna_pantalla_de_reservas(): void
    {
        $parq = User::create(['name' => 'P', 'email' => 'p@p.com', 'password' => 'secreto123', 'slug' => 'p', 'tipo_negocio' => 'parqueadero', 'activo' => true]);

        $this->actingAs($parq)->get('/admin/reservas')->assertRedirect(route('parqueadero.index'));
        $this->post('/admin/reservas', [])->assertRedirect(route('parqueadero.index'));
        $this->post('/admin/configuracion/servicios', [])->assertRedirect(route('parqueadero.index'));
    }

    public function test_los_horarios_publicos_se_consultan_segun_el_tipo_de_negocio(): void
    {
        $cancha = $this->canchas->canchas()->first();
        $profesional = $this->salon->canchas()->first();

        // Canchas: por cancha sí; por servicio no
        $this->get("/reservas/canchas/disponibilidad?fecha=2026-11-12&cancha_id={$cancha->id}")->assertOk();
        $this->get('/reservas/canchas/disponibilidad-servicio?fecha=2026-11-12&servicio_ids[]=1')->assertNotFound();

        // Salón: por servicio sí; por "cancha" no (no se exponen las citas de sus profesionales)
        $servicio = $this->salon->servicios()->first();
        $this->get("/reservas/salon/disponibilidad-servicio?fecha=2026-11-12&servicio_ids[]={$servicio->id}")->assertOk();
        $this->get("/reservas/salon/disponibilidad?fecha=2026-11-12&cancha_id={$profesional->id}")->assertNotFound();
    }

    public function test_el_superadmin_no_agrega_servicios_a_canchas_ni_canchas_a_un_parqueadero(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'adm@prueba.com', 'password' => 'secreto123', 'slug' => 'adm', 'es_superadmin' => true, 'activo' => true]);
        $parq = User::create(['name' => 'P', 'email' => 'p@p.com', 'password' => 'secreto123', 'slug' => 'p', 'tipo_negocio' => 'parqueadero', 'activo' => true]);

        $this->actingAs($admin)->post("/superadmin/{$this->canchas->id}/servicios", ['nombre' => 'Corte', 'duracion' => 30])->assertNotFound();
        $this->post("/superadmin/{$parq->id}/canchas", ['nombre' => 'Cancha'])->assertNotFound();
        $this->post("/superadmin/{$this->salon->id}/servicios", ['nombre' => 'Corte', 'duracion' => 30])->assertSessionHasNoErrors();
        $this->post("/superadmin/{$this->salon->id}/canchas", ['nombre' => 'Luisa'])->assertSessionHasNoErrors();

        $this->assertSame(0, Servicio::where('user_id', $this->canchas->id)->count());
        $this->assertSame(0, Cancha::where('user_id', $parq->id)->count());
        $this->assertSame(1, Cancha::where('user_id', $this->salon->id)->where('nombre', 'Luisa')->count());
    }
}
