<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cada cuenta entra solo por la puerta y el panel de su tipo de negocio. */
class AccesoPorNegocioTest extends TestCase
{
    use RefreshDatabase;

    private function cuenta(string $tipo, array $extra = []): User
    {
        return User::create($extra + [
            'name' => "Negocio $tipo", 'email' => "$tipo@prueba.com", 'password' => 'secreto123',
            'slug' => "negocio-$tipo", 'tipo_negocio' => $tipo,
            'hora_apertura' => '06:00', 'hora_cierre' => '23:00', 'max_horas_por_reserva' => 4, 'activo' => true,
        ]);
    }

    public function test_cuenta_de_canchas_no_inicia_sesion_por_el_login_de_parqueadero(): void
    {
        $this->cuenta('canchas');

        $this->post('/login', ['email' => 'canchas@prueba.com', 'password' => 'secreto123', 'tipo' => 'parqueadero'])
            ->assertRedirect(route('login', ['tipo' => 'canchas']))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_cuenta_de_parqueadero_no_inicia_sesion_por_el_login_de_canchas_ni_de_salon(): void
    {
        $this->cuenta('parqueadero');

        foreach (['canchas', 'salon'] as $portal) {
            $this->post('/login', ['email' => 'parqueadero@prueba.com', 'password' => 'secreto123', 'tipo' => $portal])
                ->assertRedirect(route('login', ['tipo' => 'parqueadero']));
            $this->assertGuest();
        }
    }

    public function test_cada_cuenta_entra_por_su_propia_puerta(): void
    {
        $this->cuenta('canchas');
        $this->cuenta('parqueadero');

        $this->post('/login', ['email' => 'canchas@prueba.com', 'password' => 'secreto123', 'tipo' => 'canchas'])
            ->assertRedirect(route('reservas.admin'));
        $this->post('/logout');

        $this->post('/login', ['email' => 'parqueadero@prueba.com', 'password' => 'secreto123', 'tipo' => 'parqueadero'])
            ->assertRedirect(route('parqueadero.index'));
    }

    public function test_el_superadmin_puede_entrar_por_cualquier_puerta(): void
    {
        $this->cuenta('canchas', ['email' => 'admin@prueba.com', 'slug' => 'admin', 'es_superadmin' => true]);

        $this->post('/login', ['email' => 'admin@prueba.com', 'password' => 'secreto123', 'tipo' => 'parqueadero'])
            ->assertRedirect(route('superadmin.index'));
        $this->assertAuthenticated();
    }

    public function test_el_error_no_revela_si_la_clave_es_incorrecta(): void
    {
        $this->cuenta('canchas');

        $this->post('/login', ['email' => 'canchas@prueba.com', 'password' => 'mala', 'tipo' => 'parqueadero'])
            ->assertSessionHasErrors(['email' => 'Correo o contraseña incorrectos.']);
    }

    public function test_una_cuenta_de_canchas_que_abre_el_panel_de_parqueadero_vuelve_al_suyo(): void
    {
        $this->actingAs($this->cuenta('canchas'))
            ->get('/parqueadero')->assertRedirect(route('reservas.admin'));
    }

    public function test_una_cuenta_de_parqueadero_que_abre_el_panel_de_canchas_vuelve_al_suyo(): void
    {
        $this->actingAs($this->cuenta('parqueadero'))
            ->get('/admin/reservas')->assertRedirect(route('parqueadero.index'));
    }
}
