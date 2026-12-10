<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Interes;
use App\Models\Propiedad;
use App\Models\Ubicacion;
use App\Models\Usuario;
use App\Modules\CrmGestionClientes\CU34_PropiedadesRecomendadas\RecomendadorDePropiedades;

/** CU34: propiedades recomendadas en el detalle del prospecto. Las reglas finas están en la prueba unitaria. */
class CU34_PropiedadesRecomendadasTest extends SistemaTestCase
{
    private function prospecto(?Usuario $agente, array $datos = []): Cliente
    {
        static $n = 0;
        $n++;

        return Cliente::create(array_merge([
            'nombre' => 'Prospecto Afin',
            'email' => "afin{$n}@correo.com",
            'telefono' => '7200' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'tipocliente' => 'Comprador',
            'estadoseguimiento' => Cliente::NUEVO,
            'idusuario' => $agente?->idusuario,
        ], $datos));
    }

    /** Crea una propiedad en una zona propia (el helper del caso base siempre usa Equipetrol). */
    private function casa(string $titulo, string $zona, array $datos = []): Propiedad
    {
        $ubicacion = Ubicacion::create([
            'ciudad' => config('santacruz.ciudad'), 'zona' => $zona, 'direccion' => 'Calle de prueba',
            'latitud' => self::LAT_DENTRO, 'longitud' => self::LNG_DENTRO,
        ]);

        return $this->propiedad(array_merge(['titulo' => $titulo, 'idubicacion' => $ubicacion->idubicacion, 'idcategoria' => $this->categoria('Casa')->idcategoria], $datos));
    }

    private function interesar(Cliente $cliente, Propiedad $propiedad): void
    {
        Interes::create(['idpropiedad' => $propiedad->idpropiedad, 'idcliente' => $cliente->idcliente, 'fecha' => today()]);
    }

    public function test_recomienda_propiedades_parecidas_a_sus_intereses_con_las_razones(): void
    {
        $agente = $this->agente();
        $cliente = $this->prospecto($agente);
        $this->interesar($cliente, $this->casa('Casa de interes', 'Equipetrol', ['precio' => 120000]));
        $this->casa('Casa parecida', 'Equipetrol', ['precio' => 125000]);

        $this->actingAs($agente)->get(route('prospectos.show', $cliente))
            ->assertOk()
            ->assertSee('Propiedades recomendadas')
            ->assertSee('Casa parecida')
            ->assertSee('Misma zona: Equipetrol')
            ->assertSee('Precio dentro de su rango de interés');
    }

    public function test_no_recomienda_la_propiedad_que_ya_le_intereso(): void
    {
        $agente = $this->agente();
        $cliente = $this->prospecto($agente);
        $interesante = $this->casa('Casa de interes unica', 'Equipetrol');
        $this->interesar($cliente, $interesante);
        $otra = $this->casa('Casa distinta', 'Equipetrol');

        $ids = array_map(fn ($item) => $item['propiedad']->idpropiedad, RecomendadorDePropiedades::para($cliente->fresh())['items']);

        $this->assertSame([$otra->idpropiedad], $ids);
    }

    public function test_no_recomienda_propiedades_no_disponibles_ni_de_otra_operacion(): void
    {
        $agente = $this->agente();
        $cliente = $this->prospecto($agente);
        $this->interesar($cliente, $this->casa('Casa de interes', 'Equipetrol'));
        $this->casa('Casa reservada', 'Equipetrol', ['estadopropiedad' => Propiedad::RESERVADO]);
        $this->casa('Casa dada de baja', 'Equipetrol', ['estadopropiedad' => Propiedad::BAJA]);
        $this->casa('Casa en alquiler', 'Equipetrol', ['tipopropiedad' => 'Alquiler']);

        $this->actingAs($agente)->get(route('prospectos.show', $cliente))
            ->assertOk()
            ->assertDontSee('Casa reservada')
            ->assertDontSee('Casa dada de baja')
            ->assertDontSee('Casa en alquiler')
            ->assertSee('No hay propiedades disponibles que calcen');
    }

    public function test_ordena_por_mayor_afinidad(): void
    {
        $agente = $this->agente();
        $cliente = $this->prospecto($agente);
        $this->interesar($cliente, $this->casa('Casa de interes', 'Equipetrol', ['precio' => 120000, 'habitaciones' => 3]));
        $this->casa('Casa menos afin', 'Hamacas', ['precio' => 125000, 'habitaciones' => 3]);   // operación+categoría+precio+hab = 80
        $this->casa('Casa mas afin', 'Equipetrol', ['precio' => 125000, 'habitaciones' => 3]);  // + zona = 100

        $this->actingAs($agente)->get(route('prospectos.show', $cliente))
            ->assertSeeInOrder(['Casa mas afin', 'Casa menos afin']);
    }

    public function test_sin_intereses_avisa_que_no_hay_base(): void
    {
        $agente = $this->agente();
        $cliente = $this->prospecto($agente);
        $this->casa('Casa cualquiera', 'Equipetrol');

        $this->actingAs($agente)->get(route('prospectos.show', $cliente))
            ->assertOk()
            ->assertSee('Todavía no hay propiedades de interés')
            ->assertDontSee('Casa cualquiera');
    }

    public function test_un_prospecto_cerrado_no_recibe_recomendaciones(): void
    {
        $agente = $this->agente();
        $cliente = $this->prospecto($agente, ['estadoseguimiento' => Cliente::CERRADO]);
        $this->interesar($cliente, $this->casa('Casa de interes', 'Equipetrol'));
        $this->casa('Casa parecida', 'Equipetrol');

        $this->actingAs($agente)->get(route('prospectos.show', $cliente))
            ->assertOk()
            ->assertSee('cerrado, descartado o inactivo')
            ->assertDontSee('Casa parecida');
    }

    public function test_solo_el_agente_asignado_o_el_administrador_ve_el_prospecto(): void
    {
        $dueno = $this->agente();
        $cliente = $this->prospecto($dueno);

        $this->actingAs($this->agente())->get(route('prospectos.show', $cliente))->assertForbidden();
        $this->actingAs($this->admin())->get(route('prospectos.show', $cliente))->assertOk()->assertSee('Propiedades recomendadas');
    }
}
