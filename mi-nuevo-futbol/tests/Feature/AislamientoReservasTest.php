<?php

namespace Tests\Feature;

use App\Mail\ConfirmacionReserva;
use App\Models\Cancha;
use App\Models\Reserva;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** El link de reservas de cada negocio solo escribe y lee datos de ese negocio, nunca de otro. */
class AislamientoReservasTest extends TestCase
{
    use RefreshDatabase;

    private const FECHA = '2026-11-12';

    private User $a;
    private User $b;
    private Cancha $canchaA;
    private Cancha $canchaB;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-10 08:00:00', 'America/Bogota'));

        $this->a = $this->negocio('a', 'confirmacion_automatica');
        $this->b = $this->negocio('b');
        $this->canchaA = Cancha::create(['user_id' => $this->a->id, 'nombre' => 'Cancha de A', 'activa' => true]);
        $this->canchaB = Cancha::create(['user_id' => $this->b->id, 'nombre' => 'Cancha de B', 'activa' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function negocio(string $letra, ?string $extra = null): User
    {
        return User::create([
            'name' => "Negocio $letra", 'email' => "$letra@prueba.com", 'password' => 'secreto123',
            'slug' => "negocio-$letra", 'tipo_negocio' => 'canchas',
            'hora_apertura' => '06:00', 'hora_cierre' => '23:00', 'max_horas_por_reserva' => 4, 'activo' => true,
            'email_confirmacion_activo' => true,
        ] + ($extra ? [$extra => true] : []));
    }

    private function datos(Cancha $cancha, array $extra = []): array
    {
        return $extra + [
            'nombre_cliente' => 'Cliente', 'telefono' => '3001234567', 'email_cliente' => 'cliente@correo.com',
            'cancha_id' => $cancha->id, 'fecha' => self::FECHA, 'hora_inicio' => '10:00', 'duracion_horas' => 1,
        ];
    }

    public function test_la_reserva_hecha_por_el_link_de_un_negocio_queda_en_ese_negocio(): void
    {
        $this->post('/reservas/negocio-a', $this->datos($this->canchaA))->assertSessionHasNoErrors();

        $reserva = Reserva::firstOrFail();
        $this->assertSame($this->a->id, $reserva->user_id);
        $this->assertSame(0, Reserva::where('user_id', $this->b->id)->count());
    }

    public function test_el_link_de_un_negocio_no_puede_reservar_la_cancha_de_otro(): void
    {
        $this->post('/reservas/negocio-a', $this->datos($this->canchaB))->assertSessionHasErrors('cancha_id');

        $this->assertSame(0, Reserva::count());
    }

    public function test_la_disponibilidad_de_un_link_no_muestra_canchas_de_otro(): void
    {
        $this->get('/reservas/negocio-a/disponibilidad?fecha=' . self::FECHA . '&cancha_id=' . $this->canchaB->id)->assertNotFound();
    }

    public function test_la_pagina_publica_solo_lista_las_canchas_de_su_negocio(): void
    {
        $this->get('/reservas/negocio-a')->assertOk()->assertSee('Cancha de A')->assertDontSee('Cancha de B');
    }

    public function test_el_correo_de_confirmacion_sale_con_los_datos_de_su_negocio(): void
    {
        Mail::fake();
        $this->post('/reservas/negocio-a', $this->datos($this->canchaA));

        Mail::assertSent(ConfirmacionReserva::class, function ($mail) {
            return $mail->hasTo('cliente@correo.com') && $mail->reserva->usuario->is($this->a);
        });
        Mail::assertSent(ConfirmacionReserva::class, 1);
    }

    public function test_cada_panel_muestra_solo_las_reservas_de_su_negocio(): void
    {
        $this->post('/reservas/negocio-a', $this->datos($this->canchaA, ['nombre_cliente' => 'Cliente de A']));
        $this->post('/reservas/negocio-b', $this->datos($this->canchaB, ['nombre_cliente' => 'Cliente de B']));
        // Cada dueño entra desde su propio navegador: sin el aviso de "reserva recibida" que quedó en la sesión de los clientes
        $this->flushSession();

        $this->actingAs($this->a)->get('/admin/reservas?fecha=' . self::FECHA)
            ->assertSee('Cliente de A')->assertDontSee('Cliente de B');
        $this->actingAs($this->b)->get('/admin/reservas?fecha=' . self::FECHA)
            ->assertSee('Cliente de B')->assertDontSee('Cliente de A');
    }

    public function test_un_negocio_no_puede_confirmar_ni_cancelar_reservas_de_otro(): void
    {
        $this->post('/reservas/negocio-b', $this->datos($this->canchaB));
        $reserva = Reserva::firstOrFail();

        $this->actingAs($this->a)->post("/admin/reservas/{$reserva->id}/cancelar")->assertForbidden();
        $this->actingAs($this->a)->post("/admin/reservas/{$reserva->id}/confirmar")->assertForbidden();
        $this->assertNotSame('cancelada', $reserva->fresh()->estado);
    }

    public function test_el_link_de_un_parqueadero_o_del_superadmin_no_existe(): void
    {
        User::create(['name' => 'Parq', 'email' => 'p@prueba.com', 'password' => 'secreto123', 'slug' => 'parq', 'tipo_negocio' => 'parqueadero', 'activo' => true]);
        User::create(['name' => 'Admin', 'email' => 'adm@prueba.com', 'password' => 'secreto123', 'slug' => 'adm', 'tipo_negocio' => 'canchas', 'es_superadmin' => true, 'activo' => true]);

        foreach (['parq', 'adm'] as $slug) {
            $this->get("/reservas/$slug")->assertNotFound();
            $this->post("/reservas/$slug", $this->datos($this->canchaA))->assertNotFound();
        }
    }
}
