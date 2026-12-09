<?php

namespace Tests\Feature;

use App\Modules\BusquedaConsulta\CU32_BusquedaInteligente\InterpretadorDeBusqueda;
use App\Models\Ubicacion;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * CU32: Búsqueda inteligente en lenguaje natural (extiende CU9/CU10).
 * TODAS las pruebas usan Http::fake(): nunca hay llamadas reales ni llave real.
 */
class CU32_BusquedaInteligenteTest extends SistemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.ia.key' => 'clave-de-prueba-falsa', 'services.ia.modelo' => 'modelo-de-prueba']);
        Http::preventStrayRequests();
    }

    /** La IA falsa responde este JSON de filtros (o texto crudo). */
    private function iaFalsa(array|string $filtros): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(fn (Request $peticion) => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => is_string($filtros) ? $filtros : json_encode($filtros)]]]]],
        ]));
    }

    /** Id de una ubicación con la zona dada (el helper propiedad() usa siempre la zona Equipetrol). */
    private function zona(string $nombre): int
    {
        return Ubicacion::create(['ciudad' => 'Santa Cruz de la Sierra', 'zona' => $nombre, 'direccion' => 'Calle 5', 'latitud' => self::LAT_DENTRO, 'longitud' => self::LNG_DENTRO])->idubicacion;
    }

    private function buscar(string $frase = 'casa en Equipetrol')
    {
        return $this->post(route('catalogo.inteligente'), ['frase' => $frase]);
    }

    public function test_traduce_la_frase_a_filtros_y_muestra_solo_lo_que_coincide(): void
    {
        $casa = $this->categoria('Casa');
        $depto = $this->categoria('Departamento');
        $this->propiedad(['titulo' => 'Casa que coincide', 'idcategoria' => $casa->idcategoria, 'tipopropiedad' => 'Venta', 'precio' => 120000, 'habitaciones' => 3, 'sector' => 'Equipetrol']);
        $this->propiedad(['titulo' => 'Casa muy cara', 'idcategoria' => $casa->idcategoria, 'tipopropiedad' => 'Venta', 'precio' => 400000, 'habitaciones' => 3, 'sector' => 'Equipetrol']);
        $this->propiedad(['titulo' => 'Depto equivocado', 'idcategoria' => $depto->idcategoria, 'tipopropiedad' => 'Venta', 'precio' => 100000, 'habitaciones' => 3, 'sector' => 'Equipetrol']);
        $this->propiedad(['titulo' => 'Casa en otro sector', 'idcategoria' => $casa->idcategoria, 'tipopropiedad' => 'Venta', 'precio' => 100000, 'habitaciones' => 3, 'sector' => 'Urbarí', 'idubicacion' => $this->zona('Urbarí')]);

        $this->iaFalsa(['tipo' => 'Venta', 'categoria' => 'Casa', 'precio_max' => 150000, 'lugar' => 'Equipetrol', 'habitaciones' => 3]);

        $respuesta = $this->buscar('casa de 3 habitaciones en Equipetrol, máximo 150 mil dólares');

        $respuesta->assertRedirect(route('catalogo.index', [
            'tipo' => 'Venta',
            'categoria' => $casa->idcategoria,
            'q' => 'Equipetrol',
            'habitaciones' => 3,
            'precio_max' => 150000.0,
        ]));

        $this->followRedirects($respuesta)
            ->assertSee('Casa que coincide')
            ->assertDontSee('Casa muy cara')
            ->assertDontSee('Depto equivocado')
            ->assertDontSee('Casa en otro sector')
            ->assertSee('Búsqueda: Equipetrol');
    }

    public function test_la_ia_recibe_la_frase_y_las_listas_pero_no_datos_de_la_base(): void
    {
        $this->categoria('Casa');
        $this->propiedad(['titulo' => 'Secreto de la base de datos']);
        $this->iaFalsa(['tipo' => 'Venta']);

        $this->buscar('algo barato');

        Http::assertSent(function (Request $peticion) {
            $instruccion = $peticion['systemInstruction']['parts'][0]['text'];

            return $peticion['contents'][0]['parts'][0]['text'] === 'algo barato'
                && str_contains($instruccion, 'Casa')
                && str_contains($instruccion, 'Equipetrol')
                && ! str_contains(json_encode($peticion->data()), 'Secreto de la base de datos');
        });
    }

    public function test_descarta_los_valores_inventados_por_la_ia(): void
    {
        $this->categoria('Casa');
        $this->iaFalsa(['tipo' => 'Permuta', 'categoria' => 'Castillo', 'habitaciones' => -2, 'precio_max' => 'mucho']);

        $this->buscar('un castillo')
            ->assertRedirect(route('catalogo.index'))
            ->assertSessionHas('aviso_ia', InterpretadorDeBusqueda::NO_RECONOCIDO);
    }

    public function test_se_queda_solo_con_lo_valido_de_la_propuesta(): void
    {
        $this->iaFalsa(['tipo' => 'Alquiler', 'categoria' => 'Castillo']);

        $this->buscar('alquiler de un castillo')->assertRedirect(route('catalogo.index', ['tipo' => 'Alquiler']));
    }

    public function test_reconoce_tipo_y_sector_sin_importar_tildes_ni_mayusculas(): void
    {
        $this->iaFalsa(['tipo' => 'anticretico', 'lugar' => 'urbari']);

        $this->buscar('anticretico en urbari')->assertRedirect(route('catalogo.index', ['tipo' => 'Anticrético', 'q' => 'Urbarí']));
    }

    public function test_encuentra_propiedades_que_tienen_el_lugar_en_la_zona_aunque_no_tengan_sector(): void
    {
        $this->propiedad(['titulo' => 'Solo con zona', 'sector' => null]); // su zona es Equipetrol y no tiene sector
        $this->propiedad(['titulo' => 'En otro lado', 'sector' => 'Urbarí', 'idubicacion' => $this->zona('Urbarí')]);
        $this->iaFalsa(['lugar' => 'Equipetrol']);

        $this->followRedirects($this->buscar('algo en Equipetrol'))->assertSee('Solo con zona')->assertDontSee('En otro lado');
    }

    public function test_limpia_el_lugar_de_caracteres_raros(): void
    {
        $this->iaFalsa(['lugar' => "Plan 3000'; DROP TABLE propiedad;--"]);

        $this->buscar('plan 3000')->assertRedirect(route('catalogo.index', ['q' => 'Plan 3000 DROP TABLE propiedad--']));
    }

    public function test_descarta_un_rango_incoherente(): void
    {
        $this->iaFalsa(['tipo' => 'Venta', 'precio_min' => 300000, 'precio_max' => 100000]);

        $this->buscar('mas de 300 mil y menos de 100 mil')->assertRedirect(route('catalogo.index', ['tipo' => 'Venta']));
    }

    public function test_si_no_es_una_busqueda_de_propiedades_avisa(): void
    {
        $this->iaFalsa(['tipo' => null]);

        $this->buscar('cuál es la capital de Francia')
            ->assertRedirect(route('catalogo.index'))
            ->assertSessionHas('aviso_ia', InterpretadorDeBusqueda::NO_RECONOCIDO);
    }

    public function test_si_la_ia_no_responde_o_contesta_algo_que_no_es_json_avisa(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('error', 500)]);

        $this->buscar()->assertRedirect(route('catalogo.index'))->assertSessionHas('aviso_ia', InterpretadorDeBusqueda::SERVICIO);

        $this->iaFalsa('esto no es json');

        $this->buscar()->assertSessionHas('aviso_ia', InterpretadorDeBusqueda::SERVICIO);
    }

    public function test_sin_llave_de_ia_la_caja_no_se_muestra_y_el_catalogo_sigue_funcionando(): void
    {
        $this->propiedad(['titulo' => 'Sigue visible']);
        config(['services.ia.key' => null]);

        $this->get(route('catalogo.index'))->assertOk()->assertSee('Sigue visible')->assertDontSee('Buscar con IA');

        $this->buscar()->assertRedirect(route('catalogo.index'))->assertSessionHas('aviso_ia');
        Http::assertNothingSent();
    }

    public function test_con_llave_de_ia_la_caja_se_muestra(): void
    {
        $this->get(route('catalogo.index'))->assertOk()->assertSee('Buscar con IA');
    }

    public function test_valida_la_frase(): void
    {
        $this->from(route('catalogo.index'))->post(route('catalogo.inteligente'), ['frase' => ''])->assertSessionHasErrors('frase');
        $this->from(route('catalogo.index'))->post(route('catalogo.inteligente'), ['frase' => str_repeat('a', 201)])->assertSessionHasErrors('frase');
        Http::assertNothingSent();
    }

    public function test_es_publico_y_no_pide_iniciar_sesion(): void
    {
        $this->iaFalsa(['tipo' => 'Venta']);

        $this->buscar()->assertRedirect(route('catalogo.index', ['tipo' => 'Venta']));
    }
}
