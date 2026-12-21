<?php

namespace Tests\Feature;

use App\Mail\ConfirmacionReserva;
use App\Models\Cancha;
use App\Models\Reserva;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Límite de intentos, anti-spam de reservas, contraseñas, cabeceras de seguridad y cancelación por el cliente. */
class ProteccionesTest extends TestCase
{
    use RefreshDatabase;

    private User $negocio;
    private Cancha $cancha;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-10 08:00:00', 'America/Bogota'));

        $this->negocio = User::create([
            'name' => 'Canchas', 'email' => 'c@prueba.com', 'password' => 'secreto123', 'slug' => 'canchas',
            'tipo_negocio' => 'canchas', 'hora_apertura' => '06:00', 'hora_cierre' => '23:00', 'max_horas_por_reserva' => 4,
            'activo' => true, 'confirmacion_automatica' => true, 'email_confirmacion_activo' => true,
        ]);
        $this->cancha = Cancha::create(['user_id' => $this->negocio->id, 'nombre' => 'Cancha 1', 'activa' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reservar(string $hora, string $telefono = '3001234567'): \Illuminate\Testing\TestResponse
    {
        return $this->post('/reservas/canchas', [
            'nombre_cliente' => 'Cliente', 'telefono' => $telefono, 'email_cliente' => 'cliente@correo.com',
            'cancha_id' => $this->cancha->id, 'fecha' => '2026-11-12', 'hora_inicio' => $hora, 'duracion_horas' => 1,
        ]);
    }

    // ---- 1. Login ----

    public function test_el_login_se_bloquea_tras_cinco_intentos_fallidos(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'c@prueba.com', 'password' => 'mala'])
                ->assertSessionHasErrors(['email' => 'Correo o contraseña incorrectos.']);
        }

        // Con el sexto, aunque la clave sea la correcta, se pide esperar
        $this->post('/login', ['email' => 'c@prueba.com', 'password' => 'secreto123'])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_un_inicio_de_sesion_correcto_reinicia_el_contador(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['email' => 'c@prueba.com', 'password' => 'mala']);
        }
        $this->post('/login', ['email' => 'c@prueba.com', 'password' => 'secreto123'])->assertRedirect();
        $this->assertAuthenticated();
    }

    // ---- 2. Reservas del público ----

    public function test_un_telefono_no_puede_hacer_mas_de_cinco_reservas_al_dia(): void
    {
        foreach (['08:00', '09:00', '10:00', '11:00', '12:00'] as $hora) {
            $this->reservar($hora)->assertSessionHasNoErrors();
        }

        $this->reservar('13:00')->assertSessionHasErrors('telefono');
        $this->assertSame(5, Reserva::count());

        // Otro teléfono no se ve afectado
        $this->reservar('13:00', '3119998888')->assertSessionHasNoErrors();
    }

    public function test_una_conexion_no_puede_hacer_mas_de_diez_reservas_por_hora(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->reservar(sprintf('%02d:00', 6 + $i), '31000000' . $i);
        }

        $this->reservar('18:00', '3109999999')->assertSessionHasErrors('telefono');
        $this->assertSame(10, Reserva::count());
    }

    // ---- 4. Contraseñas ----

    public function test_las_cuentas_nuevas_exigen_al_menos_ocho_caracteres(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'adm@prueba.com', 'password' => 'secreto123', 'slug' => 'adm', 'es_superadmin' => true, 'activo' => true]);

        $base = ['name' => 'Nuevo', 'email' => 'nuevo@prueba.com', 'tipo_negocio' => 'canchas'];
        $this->actingAs($admin)->post('/superadmin/crear', $base + ['password' => '1234567'])->assertSessionHasErrors('password');
        $this->actingAs($admin)->post('/superadmin/crear', $base + ['password' => '12345678'])->assertSessionHasNoErrors();
    }

    // ---- 5. Cabeceras ----

    public function test_las_respuestas_llevan_cabeceras_de_seguridad(): void
    {
        $r = $this->get('/login');

        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("frame-ancestors 'self'", $r->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('https://cdnjs.cloudflare.com', $r->headers->get('Content-Security-Policy'));
    }

    // ---- 7. Índice ----

    public function test_existe_el_indice_de_reservas_por_negocio_y_fecha(): void
    {
        $this->assertTrue(Schema::hasIndex('reservas', ['user_id', 'fecha']));
    }

    // ---- 9. Cancelación por el cliente ----

    private function reservaConfirmada(): Reserva
    {
        Mail::fake();
        $this->reservar('10:00')->assertSessionHasNoErrors();

        return Reserva::firstOrFail();
    }

    public function test_el_correo_de_confirmacion_trae_el_enlace_para_cancelar(): void
    {
        $reserva = $this->reservaConfirmada();

        Mail::assertSent(ConfirmacionReserva::class, function (ConfirmacionReserva $mail) use ($reserva) {
            $html = $mail->render();

            return str_contains($html, 'Cancelar mi reserva') && str_contains($html, '/cancelar-reserva/' . $reserva->id);
        });
    }

    public function test_el_cliente_cancela_con_el_enlace_firmado(): void
    {
        $reserva = $this->reservaConfirmada();
        $url = URL::temporarySignedRoute('reservas.cancelacion', now()->addDay(), ['reserva' => $reserva->id]);

        $this->get($url)->assertOk()->assertSee('¿Quieres cancelar tu reserva?');
        $this->assertSame('confirmada', $reserva->fresh()->estado, 'solo ver el enlace no debe cancelar');

        $this->post($url)->assertOk()->assertSee('Tu reserva quedó cancelada');
        $this->assertSame('cancelada', $reserva->fresh()->estado);
    }

    public function test_un_enlace_sin_firma_o_alterado_no_cancela(): void
    {
        $reserva = $this->reservaConfirmada();

        $this->post("/cancelar-reserva/{$reserva->id}")->assertForbidden();

        $otra = Reserva::create([
            'user_id' => $this->negocio->id, 'cancha_id' => $this->cancha->id, 'nombre_cliente' => 'Otro', 'telefono' => '3000000000',
            'fecha' => '2026-11-12', 'hora_inicio' => '15:00:00', 'hora_fin' => '16:00:00', 'duracion_horas' => 1, 'estado' => 'confirmada',
        ]);
        $url = URL::temporarySignedRoute('reservas.cancelacion', now()->addDay(), ['reserva' => $reserva->id]);
        $this->post(str_replace("/{$reserva->id}?", "/{$otra->id}?", $url))->assertForbidden();
        $this->assertSame('confirmada', $otra->fresh()->estado);
    }

    public function test_no_se_puede_cancelar_en_linea_una_reserva_que_ya_empezo(): void
    {
        $reserva = $this->reservaConfirmada();
        $url = URL::temporarySignedRoute('reservas.cancelacion', now()->addDays(5), ['reserva' => $reserva->id]);

        Carbon::setTestNow(Carbon::parse('2026-11-12 10:30:00', 'America/Bogota'));
        $this->post($url)->assertOk()->assertSee('Ya no se puede cancelar en línea');
        $this->assertSame('confirmada', $reserva->fresh()->estado);
    }
}
