<?php

namespace Tests\Feature;

use App\Models\Cancha;
use Tests\TestCase;

class DescuentoDosHorasTest extends TestCase
{
    public function test_el_descuento_solo_aplica_con_dos_horas_o_mas(): void
    {
        $cancha = new Cancha(['precio_hora' => 90000, 'descuento_2h' => 10]);

        $this->assertSame(90000.0, $cancha->precioTotal(1));
        $this->assertSame(162000.0, $cancha->precioTotal(2));
        $this->assertSame(243000.0, $cancha->precioTotal(3));
    }

    public function test_sin_descuento_o_sin_precio(): void
    {
        $this->assertSame(180000.0, (new Cancha(['precio_hora' => 90000, 'descuento_2h' => 0]))->precioTotal(2));
        $this->assertNull((new Cancha(['descuento_2h' => 10]))->precioTotal(2));
    }
}
