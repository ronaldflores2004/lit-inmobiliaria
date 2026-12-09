<?php

namespace Tests\Unit;

use App\Modules\CrmGestionClientes\CU33_PuntajeProspectos\CalculadorDePuntaje;
use PHPUnit\Framework\TestCase;

/** CU33: reglas del puntaje del prospecto (función pura: no usa base de datos ni IA). */
class CU33_CalculadorDePuntajeTest extends TestCase
{
    private function puntaje(array $datos): array
    {
        return CalculadorDePuntaje::calcular($datos + ['estadoseguimiento' => 'NUEVO', 'activo' => true]);
    }

    public function test_un_prospecto_nuevo_sin_actividad_tiene_cero_y_es_frio(): void
    {
        $r = $this->puntaje([]);

        $this->assertTrue($r['puntuado']);
        $this->assertSame(0, $r['puntaje']);
        $this->assertSame('Frío', $r['nivel']);
        $this->assertSame('frio', $r['clave']);
        $this->assertSame([], $r['razones']);
    }

    public function test_los_intereses_suman_10_cada_uno_hasta_20(): void
    {
        $this->assertSame(10, $this->puntaje(['intereses' => 1])['puntaje']);
        $this->assertSame(20, $this->puntaje(['intereses' => 2])['puntaje']);
        $this->assertSame(20, $this->puntaje(['intereses' => 7])['puntaje']);
    }

    public function test_visitas_reserva_y_contactos_suman_segun_las_reglas(): void
    {
        $this->assertSame(10, $this->puntaje(['visitas_activas' => 3])['puntaje']);     // la cantidad no importa, solo si tiene
        $this->assertSame(15, $this->puntaje(['visitas_realizadas' => 2])['puntaje']);
        $this->assertSame(30, $this->puntaje(['reservas_vigentes' => 1])['puntaje']);
        $this->assertSame(3, $this->puntaje(['seguimientos' => 1])['puntaje']);
        $this->assertSame(9, $this->puntaje(['seguimientos' => 3])['puntaje']);
        $this->assertSame(9, $this->puntaje(['seguimientos' => 10])['puntaje']);        // máximo 9
    }

    public function test_el_estado_de_seguimiento_suma(): void
    {
        $this->assertSame(5, $this->puntaje(['estadoseguimiento' => 'CONTACTADO'])['puntaje']);
        $this->assertSame(15, $this->puntaje(['estadoseguimiento' => 'EN_NEGOCIACION'])['puntaje']);
        $this->assertSame(0, $this->puntaje(['estadoseguimiento' => 'NUEVO'])['puntaje']);
    }

    public function test_la_actividad_reciente_suma_segun_los_dias(): void
    {
        $this->assertSame(15, $this->puntaje(['dias_ultima_actividad' => 0])['puntaje']);
        $this->assertSame(15, $this->puntaje(['dias_ultima_actividad' => 7])['puntaje']);
        $this->assertSame(8, $this->puntaje(['dias_ultima_actividad' => 8])['puntaje']);
        $this->assertSame(8, $this->puntaje(['dias_ultima_actividad' => 30])['puntaje']);
        $this->assertSame(0, $this->puntaje(['dias_ultima_actividad' => 31])['puntaje']);
        $this->assertSame(0, $this->puntaje(['dias_ultima_actividad' => null])['puntaje']);
    }

    public function test_los_limites_de_cada_nivel(): void
    {
        // 20 (intereses) + 9 (contactos) = 29: frío
        $this->assertSame('frio', $this->puntaje(['intereses' => 2, 'seguimientos' => 3])['clave']);
        // 20 + 10 (visita programada) = 30: tibio
        $this->assertSame('tibio', $this->puntaje(['intereses' => 2, 'visitas_activas' => 1])['clave']);
        // 30 (reserva) + 15 (visita realizada) + 5 (contactado) + 9 (contactos) = 59: tibio
        $r = $this->puntaje(['reservas_vigentes' => 1, 'visitas_realizadas' => 1, 'estadoseguimiento' => 'CONTACTADO', 'seguimientos' => 3]);
        $this->assertSame(59, $r['puntaje']);
        $this->assertSame('tibio', $r['clave']);
        // 30 + 15 + 15 (en negociación) = 60: caliente
        $r = $this->puntaje(['reservas_vigentes' => 1, 'visitas_realizadas' => 1, 'estadoseguimiento' => 'EN_NEGOCIACION']);
        $this->assertSame(60, $r['puntaje']);
        $this->assertSame('Caliente', $r['nivel']);
    }

    public function test_el_total_se_limita_a_100(): void
    {
        $r = $this->puntaje([
            'intereses' => 5, 'visitas_activas' => 1, 'visitas_realizadas' => 1, 'reservas_vigentes' => 1,
            'estadoseguimiento' => 'EN_NEGOCIACION', 'seguimientos' => 9, 'dias_ultima_actividad' => 0,
        ]);

        $this->assertSame(100, $r['puntaje']);
        $this->assertSame('Caliente', $r['nivel']);
    }

    public function test_cada_punto_tiene_su_razon_y_las_razones_suman_el_puntaje(): void
    {
        $r = $this->puntaje(['intereses' => 1, 'visitas_realizadas' => 1, 'dias_ultima_actividad' => 2]);

        $this->assertSame([[10, 'Interés en 1 propiedad'], [15, 'Ya visitó una propiedad'], [15, 'Actividad en los últimos 7 días']], $r['razones']);
        $this->assertSame(40, array_sum(array_column($r['razones'], 0)));
        $this->assertSame(40, $r['puntaje']);
    }

    public function test_cerrados_descartados_e_inactivos_no_tienen_puntaje(): void
    {
        foreach ([['estadoseguimiento' => 'CERRADO'], ['estadoseguimiento' => 'DESCARTADO'], ['activo' => false]] as $caso) {
            $r = CalculadorDePuntaje::calcular($caso + ['intereses' => 5, 'reservas_vigentes' => 1]);

            $this->assertFalse($r['puntuado']);
            $this->assertNull($r['puntaje']);
            $this->assertNull($r['nivel']);
        }
    }

    public function test_los_valores_negativos_se_ignoran(): void
    {
        $this->assertSame(0, $this->puntaje(['intereses' => -3, 'seguimientos' => -1])['puntaje']);
    }
}
