<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El super admin elige los colores de su propio panel; los negocios siguen eligiendo los suyos. */
class ColoresSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $negocio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Admin', 'email' => 'adm@prueba.com', 'password' => 'secreto123', 'slug' => 'adm', 'es_superadmin' => true, 'activo' => true]);
        $this->negocio = User::create(['name' => 'Canchas', 'email' => 'c@prueba.com', 'password' => 'secreto123', 'slug' => 'canchas', 'tipo_negocio' => 'canchas', 'activo' => true]);
    }

    public function test_el_superadmin_ve_la_pantalla_de_colores_y_el_enlace(): void
    {
        $this->actingAs($this->admin)->get('/superadmin/colores')->assertOk()->assertSee('Colores del panel')->assertSee('name="color_primario"', false);
        $this->actingAs($this->admin)->get('/superadmin')->assertSee(route('superadmin.colores'), false);
    }

    public function test_guarda_los_colores_y_se_aplican_a_su_panel(): void
    {
        $this->actingAs($this->admin)->post('/superadmin/colores', ['color_primario' => '#1f4e8c', 'color_acento' => '#ffc247'])
            ->assertSessionHasNoErrors()->assertRedirect(route('superadmin.colores'));

        $this->assertSame('#1F4E8C', $this->admin->fresh()->color_primario);
        $this->actingAs($this->admin->fresh())->get('/superadmin')->assertSee('--turf: #1F4E8C;', false)->assertSee('--floodlight: #FFC247;', false);
    }

    public function test_rechaza_colores_invalidos(): void
    {
        $this->actingAs($this->admin)->post('/superadmin/colores', ['color_primario' => 'rojo', 'color_acento' => '#ffc247'])->assertSessionHasErrors('color_primario');
        $this->assertSame('#2F6B3C', $this->admin->fresh()->color_primario);
    }

    public function test_restablece_a_los_colores_originales(): void
    {
        $this->admin->update(['color_primario' => '#112233', 'color_acento' => '#445566']);

        $this->actingAs($this->admin)->post('/superadmin/colores', ['restablecer' => 1]);

        $this->assertSame('#2F6B3C', $this->admin->fresh()->color_primario);
        $this->assertSame('#F2A93B', $this->admin->fresh()->color_acento);
    }

    public function test_un_negocio_no_entra_a_esta_pantalla_ni_cambia_colores_ajenos(): void
    {
        $this->actingAs($this->negocio)->get('/superadmin/colores')->assertForbidden();
        $this->actingAs($this->negocio)->post('/superadmin/colores', ['color_primario' => '#112233', 'color_acento' => '#445566'])->assertForbidden();

        $this->assertSame('#2F6B3C', $this->negocio->fresh()->color_primario);
        $this->assertSame('#2F6B3C', $this->admin->fresh()->color_primario);
    }

    public function test_los_negocios_siguen_eligiendo_sus_propios_colores(): void
    {
        $this->actingAs($this->negocio)->get('/admin/configuracion?tab=marca')->assertOk()->assertSee('name="color_primario"', false);

        $this->actingAs($this->negocio)->post('/admin/configuracion/marca', ['name' => 'Canchas', 'color_primario' => '#112233', 'color_acento' => '#445566'])
            ->assertSessionHasNoErrors();

        $this->assertSame('#112233', $this->negocio->fresh()->color_primario);
        $this->assertSame('#2F6B3C', $this->admin->fresh()->color_primario, 'no afecta al super admin');
    }
}
