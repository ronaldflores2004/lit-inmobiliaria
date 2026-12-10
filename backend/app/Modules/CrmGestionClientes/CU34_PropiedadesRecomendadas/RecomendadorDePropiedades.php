<?php

namespace App\Modules\CrmGestionClientes\CU34_PropiedadesRecomendadas;

use App\Models\Cliente;
use App\Models\Interes;
use App\Models\Propiedad;

/**
 * CU34: propiedades disponibles que mejor calzan con los intereses de un prospecto (CU12).
 * Arma el perfil con las propiedades por las que preguntó, busca candidatas disponibles y las puntúa con CalculadorDeAfinidad.
 */
class RecomendadorDePropiedades
{
    public const LIMITE = 5;
    private const CANDIDATAS = 300;

    /**
     * @return array{aplica: bool, hay_base: bool, items: array<int, array{propiedad: Propiedad, afinidad: int, razones: array<int, array{0: int, 1: string}>}>}
     */
    public static function para(Cliente $cliente, int $limite = self::LIMITE): array
    {
        // Igual que el puntaje (CU33): un prospecto cerrado, descartado o inactivo ya no requiere seguimiento comercial.
        $aplica = ! in_array($cliente->estadoseguimiento, [Cliente::CERRADO, Cliente::DESCARTADO], true) && $cliente->estado === Cliente::ACTIVO;
        if (! $aplica) {
            return ['aplica' => false, 'hay_base' => false, 'items' => []];
        }

        $propiedades = Interes::where('idcliente', $cliente->idcliente)->with('propiedad.ubicacion')->get()
            ->pluck('propiedad')->filter();

        if ($propiedades->isEmpty()) {
            return ['aplica' => true, 'hay_base' => false, 'items' => []];
        }

        $perfil = self::perfil($propiedades);

        $candidatas = Propiedad::disponibles()
            ->whereNotIn('idpropiedad', $propiedades->pluck('idpropiedad')->all())
            ->whereIn('tipopropiedad', $perfil['tipos'])
            ->with(['categoria', 'ubicacion', 'imagenPrincipal'])
            ->orderByDesc('idpropiedad')
            ->limit(self::CANDIDATAS)
            ->get();

        $items = [];
        foreach ($candidatas as $p) {
            $r = CalculadorDeAfinidad::calcular($perfil, [
                'tipo' => $p->tipopropiedad,
                'idcategoria' => $p->idcategoria,
                'zona' => $p->ubicacion?->zona,
                'sector' => $p->sector,
                'precio' => (float) $p->precio,
                'habitaciones' => $p->habitaciones,
            ]);
            if ($r['recomendable']) {
                $items[] = ['propiedad' => $p, 'afinidad' => $r['afinidad'], 'razones' => $r['razones']];
            }
        }

        // Mayor afinidad primero; a igual afinidad, la más reciente.
        usort($items, fn ($a, $b) => [$b['afinidad'], $b['propiedad']->idpropiedad] <=> [$a['afinidad'], $a['propiedad']->idpropiedad]);

        return ['aplica' => true, 'hay_base' => true, 'items' => array_slice($items, 0, $limite)];
    }

    /** Perfil del prospecto a partir de las propiedades por las que preguntó. */
    private static function perfil($propiedades): array
    {
        $precios = $propiedades->pluck('precio')->map(fn ($p) => (float) $p);

        return [
            'tipos' => $propiedades->pluck('tipopropiedad')->filter()->unique()->values()->all(),
            'categorias' => $propiedades->pluck('idcategoria')->filter()->unique()->values()->all(),
            'zonas' => $propiedades->flatMap(fn ($p) => [$p->ubicacion?->zona, $p->sector])->filter()->unique()->values()->all(),
            'precio_min' => $precios->min(),
            'precio_max' => $precios->max(),
            'habitaciones' => $propiedades->pluck('habitaciones')->filter(fn ($h) => $h !== null)->unique()->values()->all(),
        ];
    }
}
