<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Interes;
use App\Models\Seguimiento;
use App\Models\Usuario;
use App\Models\Visita;

/** CU33: Puntaje de prospectos en el CRM (lista y detalle). El puntaje se calcula con reglas; la lógica fina está en la prueba unitaria. */
class CU33_PuntajeProspectosTest extends SistemaTestCase
{
    private function prospecto(string $nombre, ?Usuario $agente, array $datos = []): Cliente
    {
        static $n = 0;
        $n++;

        return Cliente::create(array_merge([
            'nombre' => $nombre,
            'email' => "puntaje{$n}@correo.com",
            'telefono' => '7100' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'tipocliente' => 'Comprador',
            'estadoseguimiento' => Cliente::NUEVO,
            'idusuario' => $agente?->idusuario,
        ], $datos));
    }

    private function interes(Cliente $cliente): void
    {
        Interes::create(['idpropiedad' => $this->propiedad()->idpropiedad, 'idcliente' => $cliente->idcliente, 'fecha' => today()]);
    }

    private function visita(Cliente $cliente, string $estado): void
    {
        static $hora = 8;
        $hora = $hora >= 17 ? 8 : $hora + 1;

        Visita::create(['idpropiedad' => $this->propiedad()->idpropiedad, 'idcliente' => $cliente->idcliente, 'fecha' => today()->addDay(), 'hora' => sprintf('%02d:00', $hora), 'estado' => $estado]);
    }

    /** 2 intereses (20) + visita realizada (15) + en negociación (15) + actividad de hoy (15) = 65 → Caliente. */
    private function prospectoCaliente(Usuario $agente, string $nombre = 'Prospecto Caliente'): Cliente
    {
        $cliente = $this->prospecto($nombre, $agente, ['estadoseguimiento' => Cliente::EN_NEGOCIACION]);
        $this->interes($cliente);
        $this->interes($cliente);
        $this->visita($cliente, Visita::REALIZADA);

        return $cliente;
    }

    public function test_el_listado_muestra_el_nivel_y_el_puntaje(): void
    {
        $agente = $this->agente();
        $this->prospectoCaliente($agente);
        $this->prospecto('Prospecto Frio', $agente);

        $this->actingAs($agente)->get(route('prospectos.index'))
            ->assertOk()
            ->assertSee('Caliente', false)
            ->assertSee('65')
            ->assertSee('Frío', false);
    }

    public function test_ordena_por_mayor_puntaje(): void
    {
        $agente = $this->agente();
        $this->prospectoCaliente($agente);              // se crea primero (id menor)
        $this->prospecto('Prospecto Frio', $agente);    // el más reciente: sin orden saldría primero

        $this->actingAs($agente)->get(route('prospectos.index'))->assertSeeInOrder(['Prospecto Frio', 'Prospecto Caliente']);
        $this->get(route('prospectos.index', ['orden' => 'puntaje']))->assertSeeInOrder(['Prospecto Caliente', 'Prospecto Frio']);
    }

    public function test_filtra_por_nivel(): void
    {
        $agente = $this->agente();
        $this->prospectoCaliente($agente);
        $this->prospecto('Prospecto Frio', $agente);

        $this->actingAs($agente)->get(route('prospectos.index', ['nivel' => 'caliente']))
            ->assertSee('Prospecto Caliente')->assertDontSee('Prospecto Frio');
        $this->get(route('prospectos.index', ['nivel' => 'frio']))
            ->assertSee('Prospecto Frio')->assertDontSee('Prospecto Caliente');
        $this->get(route('prospectos.index', ['nivel' => 'tibio']))
            ->assertDontSee('Prospecto Caliente')->assertDontSee('Prospecto Frio');
    }

    public function test_un_nivel_u_orden_invalidos_se_ignoran(): void
    {
        $agente = $this->agente();
        $this->prospectoCaliente($agente);
        $this->prospecto('Prospecto Frio', $agente);

        $this->actingAs($agente)->get(route('prospectos.index', ['nivel' => 'hirviendo', 'orden' => 'cualquiera']))
            ->assertOk()->assertSee('Prospecto Caliente')->assertSee('Prospecto Frio');
    }

    public function test_el_agente_solo_ve_los_puntajes_de_sus_prospectos_y_el_admin_los_de_todos(): void
    {
        $agente = $this->agente();
        $otro = $this->agente();
        $this->prospectoCaliente($agente, 'Mio');
        $this->prospectoCaliente($otro, 'Ajeno');

        $this->actingAs($agente)->get(route('prospectos.index', ['orden' => 'puntaje']))->assertSee('Mio')->assertDontSee('Ajeno');
        $this->actingAs($this->admin())->get(route('prospectos.index', ['orden' => 'puntaje']))->assertSee('Mio')->assertSee('Ajeno');
    }

    public function test_la_paginacion_funciona_al_ordenar_por_puntaje(): void
    {
        $agente = $this->agente();
        foreach (range(1, 12) as $i) {
            $this->prospecto("Pagina {$i}", $agente);
        }

        $this->actingAs($agente);
        $primera = $this->get(route('prospectos.index', ['orden' => 'puntaje']));
        $segunda = $this->get(route('prospectos.index', ['orden' => 'puntaje', 'page' => 2]));

        $this->assertSame(12, $primera->viewData('prospectos')->total());
        $this->assertCount(10, $primera->viewData('prospectos')->items());
        $this->assertCount(2, $segunda->viewData('prospectos')->items());
    }

    public function test_los_cerrados_descartados_e_inactivos_no_tienen_puntaje(): void
    {
        $agente = $this->agente();
        $cerrado = $this->prospectoCaliente($agente, 'Cerrado');
        $cerrado->update(['estadoseguimiento' => Cliente::CERRADO]);
        $inactivo = $this->prospectoCaliente($agente, 'Inactivo');
        $inactivo->update(['estado' => Cliente::INACTIVO]);

        $this->actingAs($agente)->get(route('prospectos.index', ['nivel' => 'caliente']))->assertDontSee('Cerrado')->assertDontSee('Inactivo');

        $this->get(route('prospectos.show', $cerrado))->assertOk()->assertSee('no tiene puntaje');
    }

    public function test_el_detalle_muestra_el_puntaje_y_las_razones(): void
    {
        $agente = $this->agente();
        $cliente = $this->prospectoCaliente($agente);
        Seguimiento::create([
            'idcliente' => $cliente->idcliente, 'idusuario' => $agente->idusuario, 'medio' => 'LLAMADA',
            'nota' => 'Se llamó.', 'fechacontacto' => now(), 'fecharegistro' => now(),
        ]);

        // 20 + 15 + 15 + 3 (un contacto) + 15 (actividad) = 68
        $this->actingAs($agente)->get(route('prospectos.show', $cliente))
            ->assertOk()
            ->assertSee('Puntaje del prospecto')
            ->assertSee('68/100')
            ->assertSee('Interés en 2 propiedades')
            ->assertSee('Ya visitó una propiedad')
            ->assertSee('Está en negociación')
            ->assertSee('1 contacto registrado')
            ->assertSee('Actividad en los últimos 7 días');
    }

    public function test_un_prospecto_sin_actividad_muestra_cero_y_la_ayuda(): void
    {
        $agente = $this->agente();
        $cliente = $this->prospecto('Sin movimiento', $agente);

        $this->actingAs($agente)->get(route('prospectos.show', $cliente))
            ->assertOk()->assertSee('0/100')->assertSee('Todavía no hay actividad que sume puntos');
    }

    public function test_solo_agente_y_administrador_acceden(): void
    {
        $cliente = $this->prospecto('Reservado', null);

        $this->get(route('prospectos.index', ['orden' => 'puntaje']))->assertRedirect(route('login'));
        foreach ([$this->asistente(), $this->cliente()] as $usuario) {
            $this->actingAs($usuario)->get(route('prospectos.index', ['orden' => 'puntaje']))->assertForbidden();
            $this->get(route('prospectos.show', $cliente))->assertForbidden();
        }
    }
}
