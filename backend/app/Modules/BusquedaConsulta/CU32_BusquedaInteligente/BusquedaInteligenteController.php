<?php

namespace App\Modules\BusquedaConsulta\CU32_BusquedaInteligente;

use App\Http\Controllers\Controller;
use App\Modules\ReportesAdministracion\CU20_GenerarReportes\ServicioDeIa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * CU32: Búsqueda inteligente en lenguaje natural (Cliente público; extiende el CU9 y el CU10)
 * No requiere iniciar sesión. Es un comportamiento OPCIONAL: el catálogo funciona igual sin él (y sin llave de IA).
 * Precondición: el servicio de IA está configurado (GEMINI_API_KEY). Si no, la caja ni se muestra.
 * Flujo principal:
 *  1. La persona escribe lo que busca con sus palabras y pulsa "Buscar con IA"   -> buscar()
 *  2. El sistema valida la frase (obligatoria, hasta 200 caracteres)
 *  3. La IA propone los filtros (solo recibe la frase y las listas permitidas)   -> InterpretadorDeBusqueda
 *  4. El sistema valida cada valor con las reglas del CU10 y descarta lo inválido
 *  5. Redirige al catálogo con esos filtros aplicados, que muestra los resultados (CU9/CU10)
 * Flujos alternativos / excepciones: servicio sin llave o sin respuesta, frase que no es una búsqueda de propiedades,
 * frase vacía o muy larga; en todos se vuelve al catálogo con un aviso y se puede seguir con la búsqueda normal.
 * Postcondición: no se guarda nada; solo se consulta el catálogo.
 */
class BusquedaInteligenteController extends Controller
{
    public function buscar(Request $request, InterpretadorDeBusqueda $interpretador, ServicioDeIa $ia): RedirectResponse
    {
        $datos = $request->validate(
            ['frase' => ['required', 'string', 'min:3', 'max:' . InterpretadorDeBusqueda::MAXIMO]],
            [
                'frase.required' => 'Escribe qué propiedad buscas.',
                'frase.min' => 'Escribe al menos 3 caracteres.',
                'frase.max' => 'La búsqueda es demasiado larga (máximo ' . InterpretadorDeBusqueda::MAXIMO . ' caracteres).',
            ]
        );

        $frase = trim($datos['frase']);

        if (! $ia->disponible()) {
            return $this->volver('La búsqueda inteligente no está disponible por ahora. Usa la búsqueda normal o los filtros.', $frase);
        }

        try {
            $filtros = $interpretador->interpretar($frase);
        } catch (BusquedaNoEntendida $e) {
            return $this->volver($e->getMessage(), $frase);
        }

        return redirect()->route('catalogo.index', $filtros)->with('busqueda_ia', $frase);
    }

    private function volver(string $mensaje, string $frase): RedirectResponse
    {
        return redirect()->route('catalogo.index')->with('aviso_ia', $mensaje)->withInput(['frase' => $frase]);
    }
}
