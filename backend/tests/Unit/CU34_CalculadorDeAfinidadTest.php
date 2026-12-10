<?php

namespace Tests\Unit;

use App\Modules\CrmGestionClientes\CU34_PropiedadesRecomendadas\CalculadorDeAfinidad;
use PHPUnit\Framework\TestCase;

/** CU34: reglas de afinidad prospecto-propiedad (función pura: no usa base de datos ni IA). */
class CU34_CalculadorDeAfinidadTest extends TestCase
{
    private function perfil(array $cambios = []): array
    {
        return $cambios + ['tipos' => ['Venta'], 'categorias' => [1], 'zonas' => ['Equipetrol'], 'precio_min' => 100000, 'precio_max' => 150000, 'habitaciones' => [3]];
    }

    private function propiedad(array $cambios = []): array
    {
        return $cambios + ['tipo' => 'Venta', 'idcategoria' => 1, 'zona' => 'Equipetrol', 'sector' => null, 'precio' => 120000, 'habitaciones' => 3];
    }

    public function test_coincidencia_total_da_100(): void
    {
        $r = CalculadorDeAfinidad::calcular($this->perfil(), $this->propiedad());

        $this->assertSame(100, $r['afinidad']);
        $this->assertTrue($r['recomendable']);
        $this->assertCount(5, $r['razones']);
    }

    public function test_si_la_operacion_no_coincide_no_se_recomienda_aunque_todo_lo_demas_calce(): void
    {
        $r = CalculadorDeAfinidad::calcular($this->perfil(), $this->propiedad(['tipo' => 'Alquiler']));

        $this->assertSame(0, $r['afinidad']);
        $this->assertFalse($r['recomendable']);
        $this->assertSame([], $r['razones']);
    }

    public function test_solo_la_operacion_da_30_y_no_alcanza_para_recomendar(): void
    {
        $r = CalculadorDeAfinidad::calcular($this->perfil(), $this->propiedad(['idcategoria' => 9, 'zona' => 'Hamacas', 'precio' => 900000, 'habitaciones' => 8]));

        $this->assertSame(30, $r['afinidad']);
        $this->assertFalse($r['recomendable']);
    }

    public function test_operacion_mas_categoria_llega_justo_al_minimo_de_50(): void
    {
        $r = CalculadorDeAfinidad::calcular($this->perfil(), $this->propiedad(['zona' => 'Hamacas', 'precio' => 900000, 'habitaciones' => 8]));

        $this->assertSame(50, $r['afinidad']);
        $this->assertTrue($r['recomendable']);
    }

    public function test_la_zona_se_compara_sin_tildes_ni_mayusculas_y_tambien_por_sector(): void
    {
        $base = $this->propiedad(['idcategoria' => 9, 'precio' => 900000, 'habitaciones' => 8]);

        $this->assertSame(50, CalculadorDeAfinidad::calcular($this->perfil(['zonas' => ['Urbarí']]), ['zona' => 'URBARI'] + $base)['afinidad']);
        $this->assertSame(50, CalculadorDeAfinidad::calcular($this->perfil(['zonas' => ['Urbarí']]), ['zona' => 'Centro', 'sector' => 'urbari'] + $base)['afinidad']);
    }

    public function test_precio_dentro_del_rango_mas_menos_20_por_ciento(): void
    {
        $p = fn (float $precio) => CalculadorDeAfinidad::calcular($this->perfil(), $this->propiedad(['precio' => $precio, 'idcategoria' => 9, 'zona' => 'X', 'habitaciones' => 8]))['afinidad'];

        $this->assertSame(50, $p(80000));    // 100000 * 0.8: justo en el borde
        $this->assertSame(50, $p(180000));   // 150000 * 1.2: justo en el borde
        $this->assertSame(40, $p(60000));    // 100000 * 0.6: cercano
        $this->assertSame(40, $p(210000));   // 150000 * 1.4: cercano
        $this->assertSame(30, $p(59999));    // fuera de ±40 %
        $this->assertSame(30, $p(210001));
    }

    public function test_habitaciones_iguales_suman_10_y_una_de_diferencia_5(): void
    {
        $h = fn (int $n) => CalculadorDeAfinidad::calcular($this->perfil(), $this->propiedad(['habitaciones' => $n, 'idcategoria' => 9, 'zona' => 'X', 'precio' => 900000]))['afinidad'];

        $this->assertSame(40, $h(3));
        $this->assertSame(35, $h(2));
        $this->assertSame(35, $h(4));
        $this->assertSame(30, $h(5));
    }

    public function test_sin_datos_en_la_propiedad_o_en_el_perfil_no_falla(): void
    {
        $r = CalculadorDeAfinidad::calcular(['tipos' => ['Venta']], ['tipo' => 'Venta', 'precio' => 100, 'habitaciones' => null]);

        $this->assertSame(30, $r['afinidad']);
        $this->assertSame(0, CalculadorDeAfinidad::calcular([], ['tipo' => 'Venta'])['afinidad']);
    }

    public function test_cada_razon_trae_sus_puntos_y_suman_la_afinidad(): void
    {
        $r = CalculadorDeAfinidad::calcular($this->perfil(), $this->propiedad(['habitaciones' => 2]));

        $this->assertSame($r['afinidad'], array_sum(array_column($r['razones'], 0)));
        $this->assertSame([30, 20, 20, 20, 5], array_column($r['razones'], 0));
    }
}
