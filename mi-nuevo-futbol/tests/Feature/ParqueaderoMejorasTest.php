<?php

namespace Tests\Feature;

use App\Models\ParqueaderoHistorial;
use App\Models\ParqueaderoIngreso;
use App\Models\TipoVehiculo;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Caja, correcciones, descuentos, forma de pago, cupo, reglas de tarifa y recibo del parqueadero. */
class ParqueaderoMejorasTest extends TestCase
{
    use RefreshDatabase;

    private User $dueno;
    private TipoVehiculo $carro;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-10 10:00:00', 'America/Bogota'));
        $this->dueno = User::create(['name' => 'Parq', 'email' => 'p@p.com', 'password' => 'secreto123', 'slug' => 'parq', 'tipo_negocio' => 'parqueadero', 'activo' => true]);
        $this->carro = TipoVehiculo::create(['user_id' => $this->dueno->id, 'nombre' => 'Carro', 'tarifa_tipo' => 'hora', 'tarifa_valor' => 3000, 'orden' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function operador(): User
    {
        return User::create(['name' => 'Op', 'email' => 'op@p.com', 'password' => 'secreto123', 'tipo_negocio' => 'parqueadero', 'negocio_id' => $this->dueno->id, 'activo' => true]);
    }

    private function entra(string $placa = 'ABC123', ?User $como = null): ParqueaderoIngreso
    {
        $this->actingAs($como ?? $this->dueno)->post('/parqueadero/ingreso', ['placa' => $placa, 'tipo_id' => $this->carro->id]);

        return ParqueaderoIngreso::where('placa', $placa)->latest('id')->firstOrFail();
    }

    private function sale(ParqueaderoIngreso $i, array $datos = [], ?User $como = null)
    {
        return $this->actingAs($como ?? $this->dueno)->post("/parqueadero/{$i->id}/salida", $datos);
    }

    public function test_guarda_la_forma_de_pago(): void
    {
        $i = $this->entra();
        Carbon::setTestNow(now()->addHour());
        $this->sale($i, ['metodo_pago' => 'transferencia'])->assertSessionHasNoErrors();
        $i->refresh();
        $this->assertSame('transferencia', $i->metodo_pago);
        $this->assertSame(3000.0, $i->valor_cobrado);
    }

    public function test_el_dueno_aplica_descuento_con_motivo(): void
    {
        $i = $this->entra();
        Carbon::setTestNow(now()->addHour());
        $this->sale($i, ['descuento' => 1000, 'motivo' => 'Restaurante'])->assertSessionHasNoErrors();
        $i->refresh();
        $this->assertSame(2000.0, $i->valor_cobrado);
        $this->assertSame(1000.0, $i->descuento);
        $this->assertSame(3000.0, $i->valor_calculado);
    }

    public function test_el_descuento_exige_motivo_y_no_supera_el_valor(): void
    {
        $i = $this->entra();
        Carbon::setTestNow(now()->addHour());
        $this->sale($i, ['descuento' => 500])->assertSessionHasErrors('motivo');
        $this->sale($i, ['descuento' => 9000, 'motivo' => 'x'])->assertSessionHasErrors('descuento');
        $this->assertNull($i->fresh()->salida);
    }

    public function test_cortesia_deja_el_cobro_en_cero_sin_forma_de_pago(): void
    {
        $i = $this->entra();
        Carbon::setTestNow(now()->addHour());
        $this->sale($i, ['cortesia' => 1, 'motivo' => 'Invitado'])->assertSessionHasNoErrors();
        $i->refresh();
        $this->assertSame(0.0, $i->valor_cobrado);
        $this->assertNull($i->metodo_pago);
    }

    public function test_el_operador_solo_descuenta_si_el_dueno_lo_permite(): void
    {
        $op = $this->operador();
        $i = $this->entra('OPA111', $op);
        Carbon::setTestNow(now()->addHour());
        $this->sale($i, ['descuento' => 500, 'motivo' => 'x'], $op)->assertSessionHasErrors('descuento');

        $this->actingAs($this->dueno)->post('/parqueadero/equipo/ajustes', ['permite_descuento_operadores' => 1]);
        $this->sale($i, ['descuento' => 500, 'motivo' => 'x'], $op->fresh())->assertSessionHasNoErrors();
        $this->assertSame(2500.0, $i->fresh()->valor_cobrado);
    }

    public function test_cupo_maximo_bloquea_nuevos_ingresos(): void
    {
        $this->carro->update(['cupo' => 1]);
        $this->entra('AAA111');
        $this->actingAs($this->dueno)->post('/parqueadero/ingreso', ['placa' => 'BBB222', 'tipo_id' => $this->carro->id])->assertSessionHasErrors('tipo_id');
        $this->assertSame(1, ParqueaderoIngreso::count());
    }

    public function test_reglas_de_tarifa_se_guardan_y_aplican(): void
    {
        $this->actingAs($this->dueno)->post("/parqueadero/tipos/{$this->carro->id}", [
            'nombre' => 'Carro', 'tarifa_tipo' => 'hora', 'tarifa_valor' => 3000, 'gracia_minutos' => 10, 'tope_diario' => 20000, 'cupo' => 5,
        ])->assertSessionHasNoErrors();
        $this->carro->refresh();
        $this->assertSame(10, $this->carro->gracia_minutos);
        $this->assertSame(5, $this->carro->cupo);

        $i = $this->entra();
        Carbon::setTestNow(now()->addMinutes(8));
        $this->sale($i);
        $this->assertSame(0.0, $i->fresh()->valor_cobrado);
    }

    public function test_solo_el_dueno_corrige_la_entrada_y_queda_en_historial(): void
    {
        $i = $this->entra();
        $nueva = now('America/Bogota')->subHour()->format('Y-m-d\TH:i');
        $op = $this->operador();
        $this->actingAs($op)->post("/parqueadero/{$i->id}/entrada", ['entrada' => $nueva, 'motivo' => 'x'])->assertForbidden();

        $this->actingAs($this->dueno)->post("/parqueadero/{$i->id}/entrada", ['entrada' => $nueva, 'motivo' => 'Se anotó tarde'])->assertSessionHasNoErrors();
        $this->assertEquals(now()->subHour()->startOfMinute(), $i->fresh()->entrada);
        $this->assertTrue(ParqueaderoHistorial::where('accion', 'correccion')->exists());

        $futuro = now('America/Bogota')->addHour()->format('Y-m-d\TH:i');
        $this->actingAs($this->dueno)->post("/parqueadero/{$i->id}/entrada", ['entrada' => $futuro, 'motivo' => 'x'])->assertSessionHasErrors('entrada');
    }

    public function test_deshacer_salida_solo_dueno_y_vuelve_a_dentro(): void
    {
        $i = $this->entra();
        Carbon::setTestNow(now()->addHour());
        $this->sale($i);

        $this->actingAs($this->operador())->post("/parqueadero/{$i->id}/reabrir", ['motivo' => 'x'])->assertForbidden();
        $this->actingAs($this->dueno)->post("/parqueadero/{$i->id}/reabrir", ['motivo' => 'Error de cobro'])->assertSessionHasNoErrors();
        $i->refresh();
        $this->assertNull($i->salida);
        $this->assertNull($i->valor_cobrado);
    }

    public function test_no_se_deshace_una_salida_de_mas_de_un_dia(): void
    {
        $i = $this->entra();
        Carbon::setTestNow(now()->addHour());
        $this->sale($i);
        Carbon::setTestNow(now()->addDays(2));
        $this->actingAs($this->dueno)->post("/parqueadero/{$i->id}/reabrir", ['motivo' => 'x'])->assertSessionHasErrors('placa');
        $this->assertNotNull($i->fresh()->salida);
    }

    public function test_recibo_se_reimprime_y_el_operador_solo_el_suyo(): void
    {
        $op = $this->operador();
        $propio = $this->entra('OPA111', $op);
        $ajeno = $this->entra('DUE111');
        Carbon::setTestNow(now()->addHour());
        $this->sale($propio, [], $op);
        $this->sale($ajeno);

        $this->actingAs($op)->get("/parqueadero/{$propio->id}/recibo")->assertRedirect(route('parqueadero.index'))->assertSessionHas('recibo');
        $this->actingAs($op)->get("/parqueadero/{$ajeno->id}/recibo")->assertForbidden();
        $this->actingAs($this->dueno)->get("/parqueadero/{$ajeno->id}/recibo")->assertSessionHas('recibo');
    }

    public function test_la_caja_separa_por_operador_y_forma_de_pago(): void
    {
        $op = $this->operador();
        $a = $this->entra('OPA111', $op);
        $b = $this->entra('DUE111');
        Carbon::setTestNow(now()->addHour());
        $this->sale($a, ['metodo_pago' => 'transferencia'], $op);
        $this->sale($b, ['metodo_pago' => 'efectivo']);

        $this->actingAs($this->dueno)->get('/parqueadero/caja')->assertOk()->assertSee('Op')->assertSee('Parq');
        $this->actingAs($op)->get('/parqueadero/caja')->assertOk()->assertDontSee('DUE111');
    }

    public function test_la_caja_es_solo_del_propio_parqueadero(): void
    {
        $otro = User::create(['name' => 'Otro', 'email' => 'o@o.com', 'password' => 'secreto123', 'slug' => 'otro', 'tipo_negocio' => 'canchas', 'activo' => true]);
        $this->actingAs($otro)->get('/parqueadero/caja')->assertRedirect();
    }

    public function test_cobro_json_y_buscador_del_panel(): void
    {
        $i = $this->entra();
        Carbon::setTestNow(now()->addHour());
        $this->actingAs($this->dueno)->getJson("/parqueadero/{$i->id}/cobro")->assertOk()->assertJson(['valor' => 3000, 'puede_descontar' => true]);
        $this->actingAs($this->dueno)->getJson('/parqueadero/cobros')->assertOk()->assertJson([(string) $i->id => 3000]);
        $this->actingAs($this->dueno)->get('/parqueadero')->assertOk()->assertSee('btn-salida', false);
    }

    public function test_exporta_excel_con_forma_de_pago(): void
    {
        $i = $this->entra();
        Carbon::setTestNow(now()->addHour());
        $this->sale($i, ['metodo_pago' => 'transferencia']);
        $this->actingAs($this->dueno)->get('/parqueadero/dashboard/excel')->assertOk();
    }

    public function test_nit_direccion_y_telefono_de_la_marca_salen_en_el_ticket(): void
    {
        $this->actingAs($this->dueno)->post('/parqueadero/marca', [
            'name' => 'Parq', 'nit' => '900.123.456-7', 'direccion' => 'Calle 10 # 5-20', 'telefono_contacto' => '3001234567',
            'color_primario' => '#1F4E8C', 'color_acento' => '#FFC247',
        ])->assertRedirect();
        $this->assertSame('900.123.456-7', $this->dueno->fresh()->nit);

        $this->entra();
        $this->actingAs($this->dueno)->get('/parqueadero')->assertOk()
            ->assertSee('NIT 900.123.456-7', false)->assertSee('Calle 10 # 5-20', false)->assertSee('Tel. 3001234567', false)
            ->assertSee('"nit":"900.123.456-7"', false)->assertSee('"direccion":"Calle 10 # 5-20"', false)->assertSee('"telefono":"3001234567"', false);
        $this->actingAs($this->dueno)->get('/parqueadero#marca')->assertSee('name="nit"', false);
    }

    public function test_cobra_la_hora_mas_los_minutos_y_lo_deja_en_el_comprobante(): void
    {
        $this->actingAs($this->dueno)->post("/parqueadero/tipos/{$this->carro->id}", ['nombre' => 'Carro', 'tarifa_tipo' => 'hora', 'tarifa_valor' => 2000, 'tarifa_minuto' => 100])->assertSessionHasNoErrors();
        $i = $this->entra();
        Carbon::setTestNow(now()->addMinutes(72));

        $this->getJson("/parqueadero/{$i->id}/cobro")->assertJson(['valor' => 3200, 'desglose' => ['1 h × $ 2.000 = $ 2.000', '12 min × $ 100 = $ 1.200']]);
        $this->sale($i)->assertSessionHasNoErrors();

        $i->refresh();
        $this->assertSame(3200.0, $i->valor_cobrado);
        $this->assertSame(100.0, $i->tarifa_minuto);
        $this->assertSame(['1 h × $ 2.000 = $ 2.000', '12 min × $ 100 = $ 1.200'], $i->detalle_cobro);
        $this->get('/parqueadero')->assertOk()->assertSee('12 min × $ 100 = $ 1.200');
    }

    public function test_la_forma_de_cobro_sale_de_las_casillas_que_se_llenen(): void
    {
        $guardar = fn (array $precios) => $this->actingAs($this->dueno)->post("/parqueadero/tipos/{$this->carro->id}", ['nombre' => 'Carro'] + $precios);
        $cobro = fn () => [$this->carro->fresh()->tarifa_tipo, $this->carro->fresh()->tarifa_valor, $this->carro->fresh()->tarifa_minuto];

        $guardar(['tarifa_valor' => '', 'tarifa_minuto' => 50])->assertSessionHasNoErrors();
        $this->assertSame(['minuto', 50.0, null], $cobro());

        $guardar(['tarifa_valor' => 2000, 'tarifa_minuto' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['hora', 2000.0, null], $cobro());

        $guardar(['tarifa_valor' => '', 'tarifa_minuto' => ''])->assertSessionHasErrors('tarifa_valor');
        $this->get('/parqueadero')->assertOk()->assertSee('Precio del minuto')->assertDontSee('name="tarifa_tipo"', false);
    }
}
