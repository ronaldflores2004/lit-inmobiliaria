<?php

namespace App\Modules\BusquedaConsulta\CU32_BusquedaInteligente;

use App\Models\Categoria;
use App\Models\Propiedad;
use App\Modules\ReportesAdministracion\CU20_GenerarReportes\ServicioDeIa;

/**
 * CU32: convierte la frase de la persona ("casa de 3 habitaciones en Equipetrol, máximo 150 mil") en los filtros del CU10.
 * REGLA DE ORO (la misma del CU20): la IA solo PROPONE. Recibe la frase y las listas permitidas (operaciones, categorías y
 * sectores), nunca datos de la base ni de personas. Aquí se VALIDA cada valor con las mismas listas y límites que el filtro
 * manual; lo que no sea válido se descarta y nunca se consulta nada que la IA haya inventado.
 */
class InterpretadorDeBusqueda
{
    public const MAXIMO = 200;

    public const SERVICIO = 'El servicio de inteligencia artificial no respondió. Usa la búsqueda normal o los filtros.';
    public const NO_RECONOCIDO = 'No pude entender tu búsqueda. Reformúlala (por ejemplo: «departamento de 2 habitaciones en alquiler en Equipetrol») o usa los filtros.';

    public function __construct(private readonly ServicioDeIa $ia)
    {
    }

    /** Texto fijo que se le da a la IA: solo listas permitidas, nunca datos de la base. */
    public static function instruccion(array $categorias): string
    {
        return "Eres un intérprete de búsquedas de propiedades de una inmobiliaria de Santa Cruz de la Sierra (Bolivia). "
            . "Responde SOLO un objeto JSON con las claves: tipo, categoria, precio_min, precio_max, lugar, "
            . "superficie_min, superficie_max, habitaciones, banos. Usa null en lo que la persona no pida; no inventes valores.\n"
            . "- tipo debe ser uno de: " . implode(', ', Propiedad::TIPOS) . ".\n"
            . "- categoria debe ser una de: " . implode(', ', $categorias) . ".\n"
            . "- lugar es el barrio, zona o sector que la persona nombra (texto corto, solo el nombre del lugar). Algunos conocidos: "
            . implode(', ', Propiedad::SECTORES) . "; escríbelo como la persona lo dijo si no está en esa lista.\n"
            . "- Los precios son en dólares (USD) y numéricos: \"150 mil\" es 150000. Si la persona habla de bolivianos (Bs), deja los precios en null. "
            . "\"hasta\", \"máximo\" o \"menos de\" es precio_max; \"desde\", \"mínimo\" o \"más de\" es precio_min.\n"
            . "- superficie en metros cuadrados (numérica). habitaciones y baños son números enteros (la cantidad mínima que pide).\n"
            . "Si la frase no tiene nada que ver con buscar una propiedad, responde {\"tipo\": null} con todo lo demás en null.";
    }

    /**
     * Devuelve los filtros validados (claves del formulario del CU10) o lanza BusquedaNoEntendida con el motivo.
     *
     * @return array<string, int|float|string>
     *
     * @throws BusquedaNoEntendida
     */
    public function interpretar(string $frase): array
    {
        $categorias = Categoria::orderBy('nombre')->pluck('nombre', 'idcategoria');
        $propuesta = $this->ia->interpretarConInstruccion(self::instruccion($categorias->values()->all()), $frase);

        if ($propuesta === null) {
            throw new BusquedaNoEntendida(self::SERVICIO);
        }

        $filtros = $this->validar($propuesta, $categorias->all());

        if ($filtros === []) {
            throw new BusquedaNoEntendida(self::NO_RECONOCIDO);
        }

        return $filtros;
    }

    /**
     * Valida la propuesta de la IA con las reglas del CU10. Todo lo inválido se descarta.
     *
     * @param array<int, string> $categorias idcategoria => nombre
     */
    public function validar(array $propuesta, array $categorias): array
    {
        $filtros = [
            'tipo' => $this->tipo($propuesta['tipo'] ?? null),
            'categoria' => $this->categoria($propuesta['categoria'] ?? null, $categorias),
            // El lugar se busca como palabra clave (CU9): coincide con la zona, el sector, el título o la dirección, porque no todas
            // las propiedades tienen el sector registrado.
            'q' => $this->lugar($propuesta['lugar'] ?? $propuesta['sector'] ?? $propuesta['zona'] ?? null),
            'habitaciones' => $this->entero($propuesta['habitaciones'] ?? null),
            'banos' => $this->entero($propuesta['banos'] ?? null),
        ];

        [$filtros['precio_min'], $filtros['precio_max']] = $this->rango($propuesta['precio_min'] ?? null, $propuesta['precio_max'] ?? null, 99999999.99);
        [$filtros['superficie_min'], $filtros['superficie_max']] = $this->rango($propuesta['superficie_min'] ?? null, $propuesta['superficie_max'] ?? null, 999999.99);

        return array_filter($filtros, fn ($valor) => $valor !== null);
    }

    private function tipo(mixed $valor): ?string
    {
        return $this->coincidencia($valor, Propiedad::TIPOS);
    }

    /** Devuelve el elemento de la lista que coincide sin importar mayúsculas ni tildes (o null). */
    private function coincidencia(mixed $valor, array $lista): ?string
    {
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        $buscado = self::normalizar($valor);

        foreach ($lista as $elemento) {
            if (self::normalizar($elemento) === $buscado) {
                return $elemento;
            }
        }

        return null;
    }

    private function categoria(mixed $valor, array $categorias): ?int
    {
        $nombre = $this->coincidencia($valor, array_values($categorias));

        return $nombre === null ? null : (int) array_search($nombre, $categorias, true);
    }

    /**
     * Lugar: si es un sector conocido se usa su nombre oficial (con tildes); si no, texto corto y limpio. Se usa con LIKE y
     * parámetros, nunca se arma SQL con él.
     */
    private function lugar(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }

        $conocido = $this->coincidencia($valor, Propiedad::SECTORES);

        if ($conocido !== null) {
            return $conocido;
        }

        $lugar = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s.\-º]/u', '', $valor)));

        return $lugar !== '' && mb_strlen($lugar) <= 100 ? $lugar : null;
    }

    private function entero(mixed $valor): ?int
    {
        if (! is_numeric($valor) || (float) $valor < 0 || (float) $valor > 100 || (float) $valor != (int) $valor) {
            return null;
        }

        return (int) $valor;
    }

    private function numero(mixed $valor, float $maximo): ?float
    {
        if (! is_numeric($valor) || (float) $valor < 0 || (float) $valor > $maximo) {
            return null;
        }

        return (float) $valor;
    }

    /** Mínimo y máximo válidos. Si el mínimo es mayor que el máximo la propuesta es incoherente y se descartan los dos. */
    private function rango(mixed $min, mixed $max, float $limite): array
    {
        $min = $this->numero($min, $limite);
        $max = $this->numero($max, $limite);

        if ($min !== null && $max !== null && $min > $max) {
            return [null, null];
        }

        return [$min, $max];
    }

    /** Minúsculas y sin tildes, para comparar «Anticrético» con «anticretico». */
    public static function normalizar(string $texto): string
    {
        return strtr(mb_strtolower(trim($texto)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u']);
    }
}
