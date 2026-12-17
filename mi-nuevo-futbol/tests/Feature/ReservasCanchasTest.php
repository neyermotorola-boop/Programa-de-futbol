<?php

namespace Tests\Feature;

use App\Models\Cancha;
use App\Models\Reserva;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Reservas de canchas: un horario reservado queda bloqueado, sin cruces ni excepciones. */
class ReservasCanchasTest extends TestCase
{
    use RefreshDatabase;

    private const FECHA = '2026-11-12';

    private User $negocio;
    private Cancha $cancha;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-10 08:00:00', 'America/Bogota'));

        $this->negocio = User::create([
            'name' => 'Canchas Prueba', 'email' => 'c@prueba.com', 'password' => 'secreto123',
            'slug' => 'canchas-prueba', 'tipo_negocio' => 'canchas',
            'hora_apertura' => '06:00', 'hora_cierre' => '23:00', 'max_horas_por_reserva' => 4, 'activo' => true,
        ]);
        $this->cancha = Cancha::create(['user_id' => $this->negocio->id, 'nombre' => 'Cancha 1', 'activa' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reservar(string $hora, int $horas = 1, ?Cancha $cancha = null, string $fecha = self::FECHA)
    {
        return $this->post('/reservas/canchas-prueba', [
            'nombre_cliente' => 'Cliente', 'telefono' => '3001234567',
            'cancha_id' => ($cancha ?? $this->cancha)->id,
            'fecha' => $fecha, 'hora_inicio' => $hora, 'duracion_horas' => $horas,
        ]);
    }

    private function total(?Cancha $cancha = null): int
    {
        return Reserva::where('cancha_id', ($cancha ?? $this->cancha)->id)->count();
    }

    public function test_una_hora_reservada_no_se_puede_volver_a_reservar(): void
    {
        $this->reservar('10:00')->assertSessionHasNoErrors();
        $this->reservar('10:00')->assertSessionHasErrors('hora_inicio');
        $this->assertSame(1, $this->total());
    }

    public function test_no_se_permiten_cruces_parciales(): void
    {
        $this->reservar('10:00', 2)->assertSessionHasNoErrors();        // 10:00 – 12:00

        $this->reservar('11:00')->assertSessionHasErrors('hora_inicio'); // dentro
        $this->reservar('09:00', 2)->assertSessionHasErrors('hora_inicio'); // termina a las 11
        $this->reservar('09:00', 4)->assertSessionHasErrors('hora_inicio'); // la envuelve
        $this->assertSame(1, $this->total());

        // Las horas contiguas sí se pueden
        $this->reservar('09:00')->assertSessionHasNoErrors();
        $this->reservar('12:00')->assertSessionHasNoErrors();
        $this->assertSame(3, $this->total());
    }

    public function test_otra_cancha_u_otro_dia_siguen_libres(): void
    {
        $otra = Cancha::create(['user_id' => $this->negocio->id, 'nombre' => 'Cancha 2', 'activa' => true]);
        $this->reservar('10:00')->assertSessionHasNoErrors();

        $this->reservar('10:00', 1, $otra)->assertSessionHasNoErrors();
        $this->reservar('10:00', 1, null, '2026-11-13')->assertSessionHasNoErrors();
    }

    public function test_una_reserva_cancelada_libera_el_horario(): void
    {
        $this->reservar('10:00');
        Reserva::first()->update(['estado' => 'cancelada']);

        $this->reservar('10:00')->assertSessionHasNoErrors();
        $this->assertSame(2, $this->total());
    }

    public function test_no_puede_terminar_despues_del_cierre_ni_dar_la_vuelta_a_medianoche(): void
    {
        $this->reservar('22:00', 2)->assertSessionHasErrors('hora_inicio'); // terminaría a las 24:00
        $this->reservar('22:00', 4)->assertSessionHasErrors('hora_inicio'); // daría la vuelta a las 02:00
        $this->reservar('05:00')->assertSessionHasErrors('hora_inicio');    // antes de abrir
        $this->assertSame(0, $this->total());

        $this->reservar('22:00')->assertSessionHasNoErrors();               // 22:00 – 23:00 cabe justo
    }

    public function test_solo_horas_en_punto(): void
    {
        $this->reservar('10:30')->assertSessionHasErrors('hora_inicio');
        $this->assertSame(0, $this->total());
    }

    public function test_no_se_reserva_en_fechas_pasadas_ni_en_canchas_inactivas(): void
    {
        $this->reservar('10:00', 1, null, '2026-11-09')->assertSessionHasErrors('fecha');

        $this->cancha->update(['activa' => false]);
        $this->reservar('10:00')->assertSessionHasErrors('cancha_id');
        $this->assertSame(0, $this->total());
    }

    public function test_no_se_reserva_la_cancha_de_otro_negocio(): void
    {
        $otroNegocio = User::create([
            'name' => 'Otro', 'email' => 'o@prueba.com', 'password' => 'secreto123',
            'slug' => 'otro', 'tipo_negocio' => 'canchas',
        ]);
        $ajena = Cancha::create(['user_id' => $otroNegocio->id, 'nombre' => 'Ajena', 'activa' => true]);

        $this->reservar('10:00', 1, $ajena)->assertSessionHasErrors('cancha_id');
        $this->assertSame(0, $this->total($ajena));
    }

    public function test_la_disponibilidad_muestra_las_horas_ocupadas(): void
    {
        $this->reservar('10:00', 2);

        $this->getJson("/reservas/canchas-prueba/disponibilidad?fecha=" . self::FECHA . "&cancha_id={$this->cancha->id}")
            ->assertOk()
            ->assertJsonPath('ocupadas.0.inicio', '10:00')
            ->assertJsonPath('ocupadas.0.fin', '12:00');
    }

    public function test_una_reserva_cancelada_no_se_puede_volver_a_confirmar(): void
    {
        $this->reservar('10:00');
        $reserva = Reserva::first();
        $reserva->update(['estado' => 'cancelada']);
        $this->reservar('10:00'); // otro cliente toma el horario

        $this->actingAs($this->negocio)->post("/admin/reservas/{$reserva->id}/confirmar");

        $this->assertSame('cancelada', $reserva->fresh()->estado);
    }

    public function test_el_dueno_registra_una_reserva_fija_ya_confirmada(): void
    {
        $this->actingAs($this->negocio)->post('/admin/reservas', [
            'nombre_cliente' => 'Equipo Fijo', 'telefono' => '3001234567', 'cancha_id' => $this->cancha->id,
            'fecha' => self::FECHA, 'hora_inicio' => '19:00', 'duracion_horas' => 2,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $r = Reserva::first();
        $this->assertSame('confirmada', $r->estado);
        $this->assertNotEmpty($r->radicado);

        // Y ese horario queda bloqueado también para el público
        $this->reservar('20:00')->assertSessionHasErrors('hora_inicio');
    }

    public function test_el_dueno_tampoco_puede_cruzar_horarios(): void
    {
        $this->reservar('19:00');
        $this->actingAs($this->negocio)->post('/admin/reservas', [
            'nombre_cliente' => 'Equipo Fijo', 'telefono' => '3001234567', 'cancha_id' => $this->cancha->id,
            'fecha' => self::FECHA, 'hora_inicio' => '19:00', 'duracion_horas' => 1,
        ])->assertSessionHasErrors('hora_inicio');

        $this->assertSame(1, $this->total());
    }

    public function test_el_panel_muestra_el_formulario_de_nueva_reserva(): void
    {
        $this->actingAs($this->negocio)->get('/admin/reservas')->assertOk()->assertSee('Nueva reserva');
    }

    public function test_el_popup_ofrece_guardar_el_comprobante(): void
    {
        $this->reservar('10:00')->assertSessionHas('reserva_ok');
        $this->followingRedirects()->post('/reservas/canchas-prueba', [
            'nombre_cliente' => 'Cliente', 'telefono' => '3001234567', 'cancha_id' => $this->cancha->id,
            'fecha' => self::FECHA, 'hora_inicio' => '12:00', 'duracion_horas' => 1,
        ])->assertSee('Guardar comprobante')->assertSee('Canchas Prueba');
    }

    public function test_el_panel_muestra_y_busca_por_numero_de_reserva(): void
    {
        $this->reservar('10:00', 1, null, '2026-11-20');
        $radicado = Reserva::first()->radicado;

        // El número aparece en la tarjeta del día
        $this->actingAs($this->negocio)->get('/admin/reservas?fecha=2026-11-20')->assertOk()->assertSee($radicado);

        // Y se encuentra desde cualquier fecha, también con solo una parte del número
        $this->actingAs($this->negocio)->get('/admin/reservas?q=' . $radicado)->assertOk()->assertSee($radicado)->assertSee('1 resultado');
        $this->actingAs($this->negocio)->get('/admin/reservas?q=Cliente')->assertOk()->assertSee($radicado);
        $this->actingAs($this->negocio)->get('/admin/reservas?q=NOEXISTE-99')->assertOk()->assertSee('No encontramos');
    }

    public function test_la_busqueda_no_muestra_reservas_de_otro_negocio(): void
    {
        $otro = User::create(['name' => 'Otro', 'email' => 'o@prueba.com', 'password' => 'secreto123', 'slug' => 'otro', 'tipo_negocio' => 'canchas', 'activo' => true]);
        $ajena = Cancha::create(['user_id' => $otro->id, 'nombre' => 'Ajena', 'activa' => true]);
        Reserva::create(['user_id' => $otro->id, 'cancha_id' => $ajena->id, 'nombre_cliente' => 'Secreto', 'telefono' => '3000000000',
            'fecha' => '2026-11-20', 'hora_inicio' => '10:00:00', 'hora_fin' => '11:00:00', 'duracion_horas' => 1, 'estado' => 'confirmada', 'radicado' => 'OTR-2026-00001']);

        $this->actingAs($this->negocio)->get('/admin/reservas?q=OTR-2026')->assertOk()->assertDontSee('Secreto')->assertSee('No encontramos');
    }

    public function test_el_popup_indica_cancelar_por_whatsapp(): void
    {
        $this->negocio->update(['telefono_contacto' => '300 123 4567']);

        $this->followingRedirects()->post('/reservas/canchas-prueba', [
            'nombre_cliente' => 'Cliente', 'telefono' => '3001234567', 'cancha_id' => $this->cancha->id,
            'fecha' => self::FECHA, 'hora_inicio' => '12:00', 'duracion_horas' => 1,
        ])->assertSee('cancelar o cambiar tu cancha', false)->assertSee('https://wa.me/573001234567', false)->assertSee('300 123 4567');
    }

    public function test_numero_de_whatsapp_del_negocio(): void
    {
        $this->assertNull($this->negocio->numeroWhatsapp());
        $this->negocio->telefono_contacto = '(300) 123-4567';
        $this->assertSame('573001234567', $this->negocio->numeroWhatsapp());
        $this->negocio->telefono_contacto = '+57 300 123 4567';
        $this->assertSame('573001234567', $this->negocio->numeroWhatsapp());
    }
}
