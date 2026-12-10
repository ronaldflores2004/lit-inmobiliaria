<?php

namespace App\Modules\CrmGestionClientes\CU34_PropiedadesRecomendadas;

/**
 * CU34: reglas de afinidad entre lo que le interesó a un prospecto y una propiedad disponible (0 a 100).
 * Es una función pura (sin IA ni base de datos): cada punto viene de una regla de negocio que se muestra como razón.
 *
 *  Regla                                                           Puntos
 *  Misma operación (Venta, Alquiler o Anticrético)                 +30  (obligatoria: si no coincide, no se recomienda)
 *  Misma categoría (Casa, Departamento...)                         +20
 *  Misma zona o sector                                             +20
 *  Precio dentro de su rango de interés (±20 %)                    +20
 *  Precio cercano a su rango (±40 %)                               +10  (si no entra en el anterior)
 *  Mismas habitaciones                                             +10
 *  Una habitación de diferencia                                    +5   (si no son las mismas)
 *
 * Se recomienda a partir de 50 puntos. El "rango de interés" va del precio más bajo al más alto de las propiedades
 * por las que el prospecto ya mostró interés (CU12).
 */
class CalculadorDeAfinidad
{
    public const MINIMO = 50;

    /**
     * @param array{tipos?: array<int, string>, categorias?: array<int, int>, zonas?: array<int, string>, precio_min?: float|int|null, precio_max?: float|int|null, habitaciones?: array<int, int>} $perfil
     * @param array{tipo?: string|null, idcategoria?: int|null, zona?: string|null, sector?: string|null, precio?: float|int|null, habitaciones?: int|null} $propiedad
     *
     * @return array{afinidad: int, recomendable: bool, razones: array<int, array{0: int, 1: string}>}
     */
    public static function calcular(array $perfil, array $propiedad): array
    {
        $tipo = $propiedad['tipo'] ?? null;
        if ($tipo === null || ! in_array($tipo, $perfil['tipos'] ?? [], true)) {
            return ['afinidad' => 0, 'recomendable' => false, 'razones' => []];
        }

        $razones = [[30, "Misma operación: {$tipo}"]];

        if (($propiedad['idcategoria'] ?? null) !== null && in_array((int) $propiedad['idcategoria'], array_map('intval', $perfil['categorias'] ?? []), true)) {
            $razones[] = [20, 'Misma categoría que sus intereses'];
        }

        $zonasInteres = array_map([self::class, 'normalizar'], $perfil['zonas'] ?? []);
        foreach (['zona', 'sector'] as $campo) {
            $lugar = $propiedad[$campo] ?? null;
            if ($lugar !== null && $lugar !== '' && in_array(self::normalizar($lugar), $zonasInteres, true)) {
                $razones[] = [20, "Misma zona: {$lugar}"];
                break;
            }
        }

        $precio = $propiedad['precio'] ?? null;
        $min = $perfil['precio_min'] ?? null;
        $max = $perfil['precio_max'] ?? null;
        if ($precio !== null && $min !== null && $max !== null) {
            if ($precio >= $min * 0.8 && $precio <= $max * 1.2) {
                $razones[] = [20, 'Precio dentro de su rango de interés'];
            } elseif ($precio >= $min * 0.6 && $precio <= $max * 1.4) {
                $razones[] = [10, 'Precio cercano a su rango de interés'];
            }
        }

        $habitaciones = $propiedad['habitaciones'] ?? null;
        if ($habitaciones !== null) {
            $deInteres = array_map('intval', $perfil['habitaciones'] ?? []);
            if (in_array((int) $habitaciones, $deInteres, true)) {
                $razones[] = [10, "Mismas habitaciones ({$habitaciones})"];
            } else {
                foreach ($deInteres as $h) {
                    if (abs($h - (int) $habitaciones) === 1) {
                        $razones[] = [5, 'Una habitación de diferencia'];
                        break;
                    }
                }
            }
        }

        $afinidad = min(100, array_sum(array_column($razones, 0)));

        return ['afinidad' => $afinidad, 'recomendable' => $afinidad >= self::MINIMO, 'razones' => $razones];
    }

    /** Compara lugares sin importar mayúsculas ni tildes ("Urbarí" = "urbari"). */
    public static function normalizar(string $texto): string
    {
        return strtr(mb_strtolower(trim($texto)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }
}
