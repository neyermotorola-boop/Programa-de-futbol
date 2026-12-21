<?php

namespace Tests\Feature;

use App\Models\Cancha;
use App\Models\Reserva;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Tests\TestCase;

/**
 * En Vercel la caché no se puede escribir. Los límites de intentos deben quedar sin efecto, nunca tumbar
 * el login ni las reservas con un error 500.
 */
class CacheRotaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-10 08:00:00', 'America/Bogota'));

        // Cualquier uso del limitador lanza el mismo error que da una caché sin permiso de escritura
        $falla = fn () => throw new RuntimeException('file_put_contents(): Failed to open stream: Read-only file system');
        RateLimiter::shouldReceive('tooManyAttempts')->andReturnUsing($falla);
        RateLimiter::shouldReceive('hit')->andReturnUsing($falla);
        RateLimiter::shouldReceive('clear')->andReturnUsing($falla);
        RateLimiter::shouldReceive('availableIn')->andReturnUsing($falla);
        RateLimiter::shouldReceive('limiter')->andReturnUsing($falla);
        RateLimiter::shouldReceive('for')->andReturnNull();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function negocio(): User
    {
        return User::create([
            'name' => 'Canchas', 'email' => 'c@prueba.com', 'password' => 'secreto123', 'slug' => 'canchas',
            'tipo_negocio' => 'canchas', 'hora_apertura' => '06:00', 'hora_cierre' => '23:00', 'max_horas_por_reserva' => 4, 'activo' => true,
        ]);
    }

    public function test_la_simulacion_de_cache_rota_es_real(): void
    {
        $this->expectException(RuntimeException::class);
        RateLimiter::hit('prueba', 60);
    }

    public function test_el_login_funciona_aunque_la_cache_falle(): void
    {
        $this->negocio();

        $this->post('/login', ['email' => 'c@prueba.com', 'password' => 'secreto123', 'tipo' => 'canchas'])
            ->assertRedirect(route('reservas.admin'));
        $this->assertAuthenticated();
    }

    public function test_un_login_incorrecto_da_el_mensaje_de_siempre_y_no_un_500(): void
    {
        $this->negocio();

        $this->post('/login', ['email' => 'c@prueba.com', 'password' => 'mala'])
            ->assertSessionHasErrors(['email' => 'Correo o contraseña incorrectos.']);
    }

    public function test_las_reservas_y_los_horarios_funcionan_aunque_la_cache_falle(): void
    {
        $negocio = $this->negocio();
        $cancha = Cancha::create(['user_id' => $negocio->id, 'nombre' => 'Cancha 1', 'activa' => true]);

        $this->get("/reservas/canchas/disponibilidad?fecha=2026-11-12&cancha_id={$cancha->id}")->assertOk();

        $this->post('/reservas/canchas', [
            'nombre_cliente' => 'Cliente', 'telefono' => '3001234567', 'cancha_id' => $cancha->id,
            'fecha' => '2026-11-12', 'hora_inicio' => '10:00', 'duracion_horas' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, Reserva::count());
    }
}
