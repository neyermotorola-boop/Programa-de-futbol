<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ImagenGuardada;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImagenGuardadaTest extends TestCase
{
    use RefreshDatabase;

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }

    public function test_la_imagen_se_guarda_en_la_base_se_ve_y_se_borra(): void
    {
        $ruta = ImagenGuardada::guardar(UploadedFile::fake()->createWithContent('foto.png', $this->png()));

        $respuesta = $this->get('/' . $ruta)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($this->png(), $respuesta->getContent());

        ImagenGuardada::borrar($ruta);
        $this->get('/' . $ruta)->assertNotFound();
    }

    public function test_el_logo_subido_en_configuracion_queda_en_la_base(): void
    {
        $negocio = User::factory()->create(['tipo_negocio' => 'cancha'])->refresh();
        $datos = ['name' => 'Prueba', 'color_primario' => '#112233', 'color_acento' => '#445566'];

        $this->actingAs($negocio)->post(route('configuracion.marca'), $datos + [
            'logo' => UploadedFile::fake()->createWithContent('logo.png', $this->png()),
        ])->assertSessionHasNoErrors();

        $ruta = $negocio->refresh()->logo_path;
        $this->assertStringStartsWith('imagen/', $ruta);
        $this->get('/' . $ruta)->assertOk();

        $this->actingAs($negocio)->post(route('configuracion.marca'), $datos + ['quitar_logo' => 1]);
        $this->assertNull($negocio->refresh()->logo_path);
        $this->get('/' . $ruta)->assertNotFound();
    }
}
