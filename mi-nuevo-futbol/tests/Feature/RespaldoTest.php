<?php

namespace Tests\Feature;

use App\Models\Cancha;
use App\Models\Reserva;
use App\Models\User;
use App\Services\Respaldo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RespaldoTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        array_map('unlink', Respaldo::listar());
        parent::tearDown();
    }

    private function datos(): User
    {
        $negocio = User::create(['name' => 'Canchas Uno', 'email' => 'u@prueba.com', 'password' => 'secreto123', 'slug' => 'uno', 'tipo_negocio' => 'canchas', 'activo' => true]);
        $cancha = Cancha::create(['user_id' => $negocio->id, 'nombre' => 'Cancha ñandú', 'activa' => true]);
        Reserva::create(['user_id' => $negocio->id, 'cancha_id' => $cancha->id, 'nombre_cliente' => 'José Peña', 'telefono' => '3001234567',
            'fecha' => '2026-12-20', 'hora_inicio' => '10:00:00', 'hora_fin' => '11:00:00', 'duracion_horas' => 1, 'estado' => 'confirmada', 'radicado' => 'CU-2026-00001']);
        DB::table('imagenes')->insert(['id' => 'abc', 'mime' => 'image/png', 'contenido' => base64_encode('logo')]);

        return $negocio;
    }

    public function test_el_respaldo_se_restaura_completo_despues_de_perder_los_datos(): void
    {
        $this->datos();
        $ruta = Respaldo::crear();
        $this->assertFileExists($ruta);

        // Se pierde todo
        DB::table('reservas')->delete();
        DB::table('canchas')->delete();
        DB::table('imagenes')->delete();
        User::query()->delete();
        $this->assertSame(0, Reserva::count());

        $filas = Respaldo::restaurar($ruta);

        $this->assertSame(1, $filas['reservas']);
        $this->assertSame('José Peña', Reserva::first()->nombre_cliente);
        $this->assertSame('CU-2026-00001', Reserva::first()->radicado);
        $this->assertSame('Cancha ñandú', Cancha::first()->nombre);
        $this->assertSame(base64_encode('logo'), DB::table('imagenes')->value('contenido'));
        $this->assertSame('uno', User::first()->slug);
    }

    public function test_restaurar_reemplaza_lo_que_haya_y_no_duplica(): void
    {
        $this->datos();
        $ruta = Respaldo::crear();

        Respaldo::restaurar($ruta);
        Respaldo::restaurar($ruta);

        $this->assertSame(1, Reserva::count());
        $this->assertSame(1, User::count());
    }

    public function test_solo_se_conservan_los_ultimos_respaldos(): void
    {
        $this->datos();
        foreach (['20260101-000001', '20260102-000001', '20260103-000001'] as $f) {
            touch(Respaldo::carpeta() . "/respaldo-{$f}.json.gz");
        }

        $this->assertSame(1, Respaldo::limpiar(2));
        $this->assertCount(2, Respaldo::listar());
    }

    public function test_solo_el_superadmin_descarga_el_respaldo(): void
    {
        $dueno = $this->datos();
        $this->actingAs($dueno)->get('/superadmin/respaldo')->assertStatus(403);

        $admin = User::create(['name' => 'Admin', 'email' => 'a@prueba.com', 'password' => 'secreto123', 'slug' => 'admin', 'activo' => true, 'es_superadmin' => true]);
        $this->actingAs($admin)->get('/superadmin/respaldo')->assertOk()->assertDownload();
    }

    public function test_las_fotos_de_diseno_estan_apagadas_por_defecto(): void
    {
        $this->assertFalse(config('canchas.disenos_activos'));
    }

    public function test_el_respaldo_nocturno_se_envia_por_correo_con_la_clave(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->datos();
        config(['canchas.cron_secret' => 'clave-larga-123', 'canchas.respaldo_email' => 'dueno@correo.com']);

        $this->getJson('/cron/respaldo')->assertStatus(403);
        $this->getJson('/cron/respaldo', ['Authorization' => 'Bearer mala'])->assertStatus(403);
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        $this->getJson('/cron/respaldo', ['Authorization' => 'Bearer clave-larga-123'])->assertOk()->assertJsonPath('ok', true);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\RespaldoDiario::class, fn ($m) => $m->hasTo('dueno@correo.com') && count($m->attachments()) === 1);
        $this->assertSame([], Respaldo::listar());   // no deja copia en el servidor
    }

    public function test_sin_clave_configurada_la_direccion_no_existe(): void
    {
        config(['canchas.cron_secret' => null]);
        $this->getJson('/cron/respaldo', ['Authorization' => 'Bearer algo'])->assertStatus(404);
    }

    public function test_si_el_correo_no_esta_configurado_avisa_el_error(): void
    {
        config(['canchas.cron_secret' => 'k', 'canchas.respaldo_email' => 'a@b.com', 'mail.default' => 'log']);
        $this->getJson('/cron/respaldo', ['Authorization' => 'Bearer k'])->assertStatus(503);
    }

    public function test_el_respaldo_se_puede_descargar_en_modo_archivo_sin_correo(): void
    {
        $this->datos();
        config(['canchas.cron_secret' => 'k', 'mail.default' => 'log']);

        $r = $this->get('/cron/respaldo?modo=archivo', ['Authorization' => 'Bearer k'])->assertOk();
        $this->assertSame('application/gzip', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('respaldo-', $r->headers->get('Content-Disposition'));
        // Es un gzip válido con el respaldo adentro
        $this->assertStringContainsString('CU-2026-00001', gzdecode($r->getContent()));
        $this->assertSame([], Respaldo::listar());

        $this->get('/cron/respaldo?modo=archivo')->assertStatus(403);
    }
}
