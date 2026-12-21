<?php

namespace Tests\Feature;

use App\Models\Mensualidad;
use App\Models\ParqueaderoHistorial;
use App\Models\ParqueaderoIngreso;
use App\Models\TipoVehiculo;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Parqueadero: ingresos, cobro de la salida, mensualidades, operadores, aislamiento entre parqueaderos e historial. */
class ParqueaderoTest extends TestCase
{
    use RefreshDatabase;

    private User $dueno;
    private TipoVehiculo $carro;
    private TipoVehiculo $moto;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-10 10:00:00', 'America/Bogota'));

        [$this->dueno, [$this->carro, $this->moto]] = $this->parqueadero('a');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: User, 1: array<TipoVehiculo>} */
    private function parqueadero(string $letra): array
    {
        $dueno = User::create([
            'name' => "Parqueadero $letra", 'email' => "$letra@parq.com", 'password' => 'secreto123', 'slug' => "parq-$letra",
            'tipo_negocio' => 'parqueadero', 'activo' => true,
        ]);
        $carro = TipoVehiculo::create(['user_id' => $dueno->id, 'nombre' => 'Carro', 'tarifa_tipo' => 'hora', 'tarifa_valor' => 3000, 'orden' => 1]);
        $moto = TipoVehiculo::create(['user_id' => $dueno->id, 'nombre' => 'Moto', 'tarifa_tipo' => 'minuto', 'tarifa_valor' => 50, 'orden' => 2]);

        return [$dueno, [$carro, $moto]];
    }

    private function operador(?User $dueno = null): User
    {
        $dueno ??= $this->dueno;

        return User::create([
            'name' => 'Operador', 'email' => 'op@parq.com', 'password' => 'secreto123', 'tipo_negocio' => 'parqueadero',
            'negocio_id' => $dueno->id, 'activo' => true,
        ]);
    }

    private function ingresar(string $placa = 'abc 123', ?TipoVehiculo $tipo = null, ?User $como = null)
    {
        return $this->actingAs($como ?? $this->dueno)->post('/parqueadero/ingreso', ['placa' => $placa, 'tipo_id' => ($tipo ?? $this->carro)->id]);
    }

    private function salirDe(ParqueaderoIngreso $ingreso, ?User $como = null)
    {
        return $this->actingAs($como ?? $this->dueno)->post("/parqueadero/{$ingreso->id}/salida");
    }

    // ---- Cálculo del valor ----

    public function test_calculo_por_hora_cobra_cada_hora_o_fraccion_completa(): void
    {
        $this->assertSame(3000.0, ParqueaderoIngreso::calcularValor(1, 'hora', 3000));
        $this->assertSame(3000.0, ParqueaderoIngreso::calcularValor(60, 'hora', 3000));
        $this->assertSame(6000.0, ParqueaderoIngreso::calcularValor(61, 'hora', 3000));
        $this->assertSame(9000.0, ParqueaderoIngreso::calcularValor(180, 'hora', 3000));
    }

    public function test_calculo_por_minuto_cobra_minutos_exactos(): void
    {
        $this->assertSame(2500.0, ParqueaderoIngreso::calcularValor(50, 'minuto', 50));
        $this->assertSame(50.0, ParqueaderoIngreso::calcularValor(1, 'minuto', 50));
    }

    // ---- Ingreso ----

    public function test_el_ingreso_normaliza_la_placa_y_queda_dentro(): void
    {
        $this->ingresar('abc-123')->assertSessionHasNoErrors();

        $ingreso = ParqueaderoIngreso::firstOrFail();
        $this->assertSame('ABC123', $ingreso->placa);
        $this->assertSame($this->dueno->id, $ingreso->user_id);
        $this->assertNull($ingreso->salida);
    }

    public function test_no_se_puede_ingresar_dos_veces_el_mismo_vehiculo(): void
    {
        $this->ingresar('ABC123');
        $this->ingresar('abc 123')->assertSessionHasErrors('placa');

        $this->assertSame(1, ParqueaderoIngreso::count());
    }

    public function test_no_se_puede_usar_un_tipo_de_vehiculo_de_otro_parqueadero(): void
    {
        [, [$carroAjeno]] = $this->parqueadero('b');

        $this->ingresar('ZZZ999', $carroAjeno)->assertSessionHasErrors('tipo_id');
        $this->assertSame(0, ParqueaderoIngreso::count());
    }

    // ---- Salida y cobro ----

    public function test_la_salida_cobra_por_horas_completas(): void
    {
        $this->ingresar('ABC123');
        $ingreso = ParqueaderoIngreso::firstOrFail();

        Carbon::setTestNow(Carbon::parse('2026-11-10 12:15:00', 'America/Bogota'));   // 2 h 15 min
        $this->salirDe($ingreso)->assertRedirect(route('parqueadero.index'));

        $ingreso->refresh();
        $this->assertSame(135, $ingreso->minutos);
        $this->assertSame(9000.0, $ingreso->valor_cobrado);   // 3 horas
        $this->assertSame('hora', $ingreso->tarifa_tipo);
        $this->assertSame($this->dueno->id, $ingreso->cobrado_por);
    }

    public function test_la_salida_cobra_por_minuto_en_las_motos(): void
    {
        $this->ingresar('MOT45A', $this->moto);
        $ingreso = ParqueaderoIngreso::firstOrFail();

        Carbon::setTestNow(Carbon::parse('2026-11-10 10:40:00', 'America/Bogota'));
        $this->salirDe($ingreso);

        $this->assertSame(2000.0, $ingreso->fresh()->valor_cobrado);   // 40 min × 50
    }

    public function test_un_cambio_de_tarifa_no_altera_lo_ya_cobrado(): void
    {
        $this->ingresar('ABC123');
        $ingreso = ParqueaderoIngreso::firstOrFail();
        Carbon::setTestNow(Carbon::parse('2026-11-10 11:00:00', 'America/Bogota'));
        $this->salirDe($ingreso);

        $this->carro->update(['tarifa_valor' => 9999]);

        $this->assertSame(3000.0, $ingreso->fresh()->valor_cobrado);
        $this->assertSame(3000.0, $ingreso->fresh()->tarifa_valor);
    }

    public function test_una_salida_ya_registrada_no_se_cobra_dos_veces(): void
    {
        $this->ingresar('ABC123');
        $ingreso = ParqueaderoIngreso::firstOrFail();
        Carbon::setTestNow(Carbon::parse('2026-11-10 11:00:00', 'America/Bogota'));
        $this->salirDe($ingreso);

        Carbon::setTestNow(Carbon::parse('2026-11-10 15:00:00', 'America/Bogota'));
        $this->salirDe($ingreso)->assertSessionHasErrors('placa');

        $this->assertSame(3000.0, $ingreso->fresh()->valor_cobrado);
        $this->assertSame(1, ParqueaderoHistorial::where('accion', 'salida')->count());
    }

    // ---- Mensualidades ----

    private function crearMensualidad(string $placa = 'ABC123', array $extra = [])
    {
        return $this->actingAs($this->dueno)->post('/parqueadero/mensualidades', $extra + [
            'placa' => $placa, 'tipo_id' => $this->carro->id, 'cliente' => 'Juan Pérez', 'telefono' => '3001234567', 'valor' => 120000, 'inicio' => '2026-11-10',
        ]);
    }

    public function test_una_mensualidad_vigente_entra_y_sale_sin_cobro(): void
    {
        $this->crearMensualidad()->assertSessionHasNoErrors();
        $this->assertSame('2026-12-10', Mensualidad::firstOrFail()->vence->toDateString());

        $this->ingresar('abc123');
        $ingreso = ParqueaderoIngreso::firstOrFail();
        $this->assertNotNull($ingreso->mensualidad_id);

        Carbon::setTestNow(Carbon::parse('2026-11-10 18:00:00', 'America/Bogota'));
        $this->salirDe($ingreso);

        $this->assertSame(0.0, $ingreso->fresh()->valor_cobrado);
        $this->assertSame('mensualidad', $ingreso->fresh()->tarifa_tipo);
    }

    public function test_una_mensualidad_vencida_paga_la_tarifa_normal(): void
    {
        $this->crearMensualidad('ABC123', ['inicio' => '2026-09-01']);   // venció el 2026-10-01
        $this->assertFalse(Mensualidad::firstOrFail()->vigente());

        $this->ingresar('ABC123');
        $ingreso = ParqueaderoIngreso::firstOrFail();
        $this->assertNull($ingreso->mensualidad_id);

        Carbon::setTestNow(Carbon::parse('2026-11-10 11:00:00', 'America/Bogota'));
        $this->salirDe($ingreso);
        $this->assertSame(3000.0, $ingreso->fresh()->valor_cobrado);
    }

    public function test_no_se_crean_dos_mensualidades_activas_para_la_misma_placa(): void
    {
        $this->crearMensualidad();
        $this->crearMensualidad('abc-123')->assertSessionHasErrors('placa');

        $this->assertSame(1, Mensualidad::count());
    }

    public function test_renovar_una_vigente_suma_el_mes_a_continuacion(): void
    {
        $this->crearMensualidad();   // vence 2026-12-10
        $m = Mensualidad::firstOrFail();

        $this->actingAs($this->dueno)->post("/parqueadero/mensualidades/{$m->id}/renovar", ['valor' => 130000]);

        $this->assertSame('2027-01-10', $m->fresh()->vence->toDateString());
        $this->assertSame(2, $m->pagos()->count());
    }

    public function test_renovar_una_vencida_cuenta_desde_hoy(): void
    {
        $this->crearMensualidad('ABC123', ['inicio' => '2026-09-01']);
        $m = Mensualidad::firstOrFail();

        $this->actingAs($this->dueno)->post("/parqueadero/mensualidades/{$m->id}/renovar", ['valor' => 120000]);

        $this->assertSame('2026-12-10', $m->fresh()->vence->toDateString());
        $this->assertTrue($m->fresh()->vigente());
    }

    // ---- Operadores ----

    public function test_el_operador_registra_ingresos_y_salidas(): void
    {
        $op = $this->operador();

        $this->ingresar('ABC123', null, $op)->assertSessionHasNoErrors();
        $ingreso = ParqueaderoIngreso::firstOrFail();
        $this->assertSame($this->dueno->id, $ingreso->user_id, 'queda en el parqueadero de su dueño');
        $this->assertSame($op->id, $ingreso->registrado_por);

        Carbon::setTestNow(Carbon::parse('2026-11-10 11:00:00', 'America/Bogota'));
        $this->salirDe($ingreso, $op);
        $this->assertSame($op->id, $ingreso->fresh()->cobrado_por);
    }

    public function test_el_operador_no_puede_anular_cambiar_tarifas_ni_administrar(): void
    {
        $op = $this->operador();
        $this->ingresar('ABC123');
        $ingreso = ParqueaderoIngreso::firstOrFail();

        $this->actingAs($op)->post("/parqueadero/{$ingreso->id}/eliminar")->assertForbidden();
        $this->actingAs($op)->post("/parqueadero/tipos/{$this->carro->id}", ['nombre' => 'Carro', 'tarifa_tipo' => 'hora', 'tarifa_valor' => 1])->assertForbidden();
        $this->actingAs($op)->post('/parqueadero/mensualidades', ['placa' => 'X', 'tipo_id' => $this->carro->id, 'cliente' => 'X', 'valor' => 1])->assertForbidden();
        $this->actingAs($op)->post('/parqueadero/equipo', ['name' => 'Otro', 'email' => 'otro@parq.com', 'password' => '12345678'])->assertForbidden();
        $this->actingAs($op)->get('/parqueadero/historial')->assertForbidden();

        $this->assertNotNull(ParqueaderoIngreso::find($ingreso->id));
        $this->assertSame(3000.0, $this->carro->fresh()->tarifa_valor);
    }

    public function test_el_operador_de_un_parqueadero_desactivado_no_entra(): void
    {
        $op = $this->operador();
        $this->dueno->update(['activo' => false]);

        $this->actingAs($op)->get('/parqueadero')->assertRedirect(route('login'));
    }

    // ---- Aislamiento ----

    public function test_un_parqueadero_no_toca_los_ingresos_de_otro(): void
    {
        [$otro, [$carroOtro]] = $this->parqueadero('b');
        $ajeno = ParqueaderoIngreso::create(['user_id' => $otro->id, 'tipo_id' => $carroOtro->id, 'vehiculo' => 'Carro', 'placa' => 'AJE123', 'entrada' => now()]);

        $this->actingAs($this->dueno)->post("/parqueadero/{$ajeno->id}/salida")->assertNotFound();
        $this->actingAs($this->dueno)->post("/parqueadero/{$ajeno->id}/eliminar")->assertNotFound();
        $this->actingAs($this->dueno)->get("/parqueadero/{$ajeno->id}/ticket")->assertNotFound();
        $this->actingAs($this->dueno)->post("/parqueadero/tipos/{$carroOtro->id}/eliminar")->assertNotFound();

        $this->assertNull($ajeno->fresh()->salida);
    }

    public function test_el_panel_solo_muestra_los_vehiculos_de_su_parqueadero(): void
    {
        [$otro, [$carroOtro]] = $this->parqueadero('b');
        ParqueaderoIngreso::create(['user_id' => $otro->id, 'tipo_id' => $carroOtro->id, 'vehiculo' => 'Carro', 'placa' => 'AJE123', 'entrada' => now()]);
        $this->ingresar('PROPIA1');

        $this->actingAs($this->dueno)->get('/parqueadero')->assertOk()->assertSee('PROPIA1')->assertDontSee('AJE123');
    }

    // ---- Anulación ----

    public function test_solo_se_anula_un_ingreso_sin_salida(): void
    {
        $this->ingresar('ABC123');
        $ingreso = ParqueaderoIngreso::firstOrFail();

        $this->actingAs($this->dueno)->post("/parqueadero/{$ingreso->id}/eliminar");
        $this->assertNull(ParqueaderoIngreso::find($ingreso->id));

        $this->ingresar('XYZ789');
        $otro = ParqueaderoIngreso::firstOrFail();
        Carbon::setTestNow(Carbon::parse('2026-11-10 11:00:00', 'America/Bogota'));
        $this->salirDe($otro);
        $this->actingAs($this->dueno)->post("/parqueadero/{$otro->id}/eliminar")->assertForbidden();
        $this->assertNotNull(ParqueaderoIngreso::find($otro->id));
    }

    // ---- Historial ----

    public function test_el_historial_registra_quien_hizo_cada_cosa(): void
    {
        $op = $this->operador();
        $this->ingresar('ABC123', null, $op);
        $ingreso = ParqueaderoIngreso::firstOrFail();
        Carbon::setTestNow(Carbon::parse('2026-11-10 11:00:00', 'America/Bogota'));
        $this->salirDe($ingreso, $op);

        $this->ingresar('BORRAR1');
        $this->actingAs($this->dueno)->post('/parqueadero/' . ParqueaderoIngreso::where('placa', 'BORRAR1')->value('id') . '/eliminar');

        $this->assertSame($op->id, ParqueaderoHistorial::where('accion', 'ingreso')->where('placa', 'ABC123')->value('actor_id'));
        $salida = ParqueaderoHistorial::where('accion', 'salida')->firstOrFail();
        $this->assertSame($op->id, $salida->actor_id);
        $this->assertStringContainsString('3.000', $salida->detalle);

        $anulacion = ParqueaderoHistorial::where('accion', 'anulacion')->firstOrFail();
        $this->assertSame($this->dueno->id, $anulacion->actor_id);
        $this->assertSame('BORRAR1', $anulacion->placa, 'el registro sobrevive aunque el ingreso se borró');
    }

    public function test_el_historial_registra_tarifas_mensualidades_y_equipo(): void
    {
        $this->actingAs($this->dueno)->post("/parqueadero/tipos/{$this->carro->id}", ['nombre' => 'Carro', 'tarifa_tipo' => 'hora', 'tarifa_valor' => 4000]);
        $this->crearMensualidad();
        $this->actingAs($this->dueno)->post('/parqueadero/equipo', ['name' => 'Ana', 'email' => 'ana@parq.com', 'password' => '12345678']);

        $this->assertStringContainsString('3.000', ParqueaderoHistorial::where('accion', 'tarifa')->firstOrFail()->detalle);
        $this->assertStringContainsString('4.000', ParqueaderoHistorial::where('accion', 'tarifa')->firstOrFail()->detalle);
        $this->assertSame(1, ParqueaderoHistorial::where('accion', 'mensualidad')->count());
        $this->assertSame(1, ParqueaderoHistorial::where('accion', 'equipo')->count());
    }

    public function test_el_dueno_ve_su_historial_y_no_el_de_otro(): void
    {
        [$otro, [$carroOtro]] = $this->parqueadero('b');
        $this->actingAs($otro)->post('/parqueadero/ingreso', ['placa' => 'OTRO999', 'tipo_id' => $carroOtro->id]);
        $this->ingresar('MIO111');

        $this->actingAs($this->dueno)->get('/parqueadero/historial')->assertOk()->assertSee('MIO111')->assertDontSee('OTRO999');
        $this->actingAs($this->dueno)->get('/parqueadero/historial?accion=salida')->assertOk()->assertDontSee('MIO111');
        $this->actingAs($this->dueno)->get('/parqueadero/historial?q=mio')->assertOk()->assertSee('MIO111');
    }

    public function test_un_negocio_de_canchas_no_entra_al_historial(): void
    {
        $canchas = User::create(['name' => 'C', 'email' => 'c@c.com', 'password' => 'secreto123', 'slug' => 'c', 'tipo_negocio' => 'canchas', 'activo' => true]);

        $this->actingAs($canchas)->get('/parqueadero/historial')->assertRedirect(route('reservas.admin'));
    }
}
