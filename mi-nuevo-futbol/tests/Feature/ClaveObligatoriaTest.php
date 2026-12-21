<?php

namespace Tests\Feature;

use App\Models\TipoVehiculo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Las cuentas con contraseña temporal deben crear una propia en su primer ingreso; las demás pueden cambiarla cuando quieran. */
class ClaveObligatoriaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Admin', 'email' => 'adm@prueba.com', 'password' => 'secreto123', 'slug' => 'adm', 'es_superadmin' => true, 'activo' => true]);
    }

    private function crearNegocioComoSuperAdmin(string $tipo = 'canchas'): User
    {
        $this->actingAs($this->admin)->post('/superadmin/crear', [
            'name' => 'Negocio Nuevo', 'email' => 'nuevo@prueba.com', 'password' => 'temporal123', 'tipo_negocio' => $tipo,
        ])->assertSessionHasNoErrors();

        return User::where('email', 'nuevo@prueba.com')->firstOrFail();
    }

    private function entrar(string $correo, string $clave, string $tipo = 'canchas')
    {
        auth()->logout();
        $this->flushSession();

        return $this->post('/login', ['email' => $correo, 'password' => $clave, 'tipo' => $tipo]);
    }

    public function test_la_cuenta_que_crea_el_superadmin_nace_con_cambio_obligatorio(): void
    {
        $this->assertTrue($this->crearNegocioComoSuperAdmin()->debe_cambiar_clave);
    }

    public function test_en_el_primer_ingreso_todo_lleva_a_cambiar_la_contrasena(): void
    {
        $this->crearNegocioComoSuperAdmin();
        $this->entrar('nuevo@prueba.com', 'temporal123');

        foreach (['/admin/reservas', '/admin/dashboard', '/admin/configuracion'] as $ruta) {
            $this->get($ruta)->assertRedirect(route('clave.cambiar'));
        }
        $this->get('/cambiar-clave')->assertOk()->assertSee('Crea tu contraseña');
    }

    public function test_al_cambiarla_queda_libre_y_la_temporal_deja_de_servir(): void
    {
        $negocio = $this->crearNegocioComoSuperAdmin();
        $this->entrar('nuevo@prueba.com', 'temporal123');

        $this->post('/cambiar-clave', ['actual' => 'temporal123', 'nueva' => 'MiClaveNueva9', 'nueva_confirmation' => 'MiClaveNueva9'])
            ->assertSessionHasNoErrors()->assertRedirect(route('reservas.admin'));

        $this->assertFalse($negocio->fresh()->debe_cambiar_clave);
        $this->get('/admin/reservas')->assertOk();

        $this->entrar('nuevo@prueba.com', 'temporal123')->assertSessionHasErrors('email');
        $this->entrar('nuevo@prueba.com', 'MiClaveNueva9')->assertRedirect(route('reservas.admin'));
        $this->get('/admin/reservas')->assertOk();
    }

    public function test_valida_la_contrasena_nueva(): void
    {
        $negocio = $this->crearNegocioComoSuperAdmin();
        $this->actingAs($negocio);

        $this->post('/cambiar-clave', ['actual' => 'mala', 'nueva' => 'MiClaveNueva9', 'nueva_confirmation' => 'MiClaveNueva9'])->assertSessionHasErrors('actual');
        $this->post('/cambiar-clave', ['actual' => 'temporal123', 'nueva' => 'corta', 'nueva_confirmation' => 'corta'])->assertSessionHasErrors('nueva');
        $this->post('/cambiar-clave', ['actual' => 'temporal123', 'nueva' => 'MiClaveNueva9', 'nueva_confirmation' => 'otra'])->assertSessionHasErrors('nueva');
        $this->post('/cambiar-clave', ['actual' => 'temporal123', 'nueva' => 'temporal123', 'nueva_confirmation' => 'temporal123'])->assertSessionHasErrors('nueva');

        $this->assertTrue(Hash::check('temporal123', $negocio->fresh()->password));
        $this->assertTrue($negocio->fresh()->debe_cambiar_clave);
    }

    public function test_adivinar_la_contrasena_actual_tiene_limite(): void
    {
        $negocio = $this->crearNegocioComoSuperAdmin();
        $this->actingAs($negocio);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/cambiar-clave', ['actual' => 'mala' . $i, 'nueva' => 'MiClaveNueva9', 'nueva_confirmation' => 'MiClaveNueva9']);
        }

        $this->post('/cambiar-clave', ['actual' => 'temporal123', 'nueva' => 'MiClaveNueva9', 'nueva_confirmation' => 'MiClaveNueva9'])->assertSessionHasErrors('actual');
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('actual'));
        $this->assertTrue(Hash::check('temporal123', $negocio->fresh()->password));
    }

    public function test_restablecer_la_clave_la_vuelve_a_marcar_como_temporal(): void
    {
        $negocio = $this->crearNegocioComoSuperAdmin();
        $negocio->update(['debe_cambiar_clave' => false]);

        $this->actingAs($this->admin)->post("/superadmin/{$negocio->id}/restablecer");
        $this->assertTrue($negocio->fresh()->debe_cambiar_clave);

        $negocio->update(['debe_cambiar_clave' => false]);
        $this->actingAs($this->admin)->post("/superadmin/{$negocio->id}/editar", [
            'name' => 'Negocio Nuevo', 'email' => 'nuevo@prueba.com', 'slug' => $negocio->slug, 'password' => 'otraclave123',
            'hora_apertura' => '06:00', 'hora_cierre' => '23:00', 'max_horas_por_reserva' => 2,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($negocio->fresh()->debe_cambiar_clave);
    }

    public function test_el_operador_que_crea_el_dueno_tambien_debe_crear_la_suya(): void
    {
        $dueno = User::create(['name' => 'Parq', 'email' => 'p@parq.com', 'password' => 'secreto123', 'slug' => 'p', 'tipo_negocio' => 'parqueadero', 'activo' => true]);
        TipoVehiculo::crearIniciales($dueno);

        $this->actingAs($dueno)->post('/parqueadero/equipo', ['name' => 'Ana', 'email' => 'ana@parq.com', 'password' => 'temporal123']);
        $operador = User::where('email', 'ana@parq.com')->firstOrFail();
        $this->assertTrue($operador->debe_cambiar_clave);

        $this->entrar('ana@parq.com', 'temporal123', 'parqueadero');
        $this->get('/parqueadero')->assertRedirect(route('clave.cambiar'));
        $this->post('/cambiar-clave', ['actual' => 'temporal123', 'nueva' => 'ClaveDeAna99', 'nueva_confirmation' => 'ClaveDeAna99']);
        $this->get('/parqueadero')->assertOk();
    }

    public function test_las_cuentas_que_ya_existian_no_estan_obligadas_pero_pueden_cambiarla(): void
    {
        $negocio = User::create(['name' => 'Viejo', 'email' => 'v@prueba.com', 'password' => 'secreto123', 'slug' => 'v', 'tipo_negocio' => 'canchas', 'activo' => true]);
        $this->assertFalse($negocio->fresh()->debe_cambiar_clave);

        $this->actingAs($negocio)->get('/admin/reservas')->assertOk()->assertSee(route('clave.cambiar'), false);
        $this->get('/cambiar-clave')->assertOk()->assertSee('Cambiar contraseña');
        $this->post('/cambiar-clave', ['actual' => 'secreto123', 'nueva' => 'NuevaClave123', 'nueva_confirmation' => 'NuevaClave123'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('NuevaClave123', $negocio->fresh()->password));
    }

    public function test_el_icono_de_contrasena_esta_en_el_panel_del_superadmin_y_del_parqueadero(): void
    {
        $this->actingAs($this->admin)->get('/superadmin')->assertSee(route('clave.cambiar'), false);

        $parq = User::create(['name' => 'Parq', 'email' => 'p@parq.com', 'password' => 'secreto123', 'slug' => 'p', 'tipo_negocio' => 'parqueadero', 'activo' => true]);
        TipoVehiculo::crearIniciales($parq);
        $this->actingAs($parq)->get('/parqueadero')->assertSee(route('clave.cambiar'), false)->assertSee(route('parqueadero.historial'), false);
    }

    public function test_se_puede_salir_aunque_falte_cambiar_la_contrasena(): void
    {
        $this->crearNegocioComoSuperAdmin();
        $this->entrar('nuevo@prueba.com', 'temporal123');

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
