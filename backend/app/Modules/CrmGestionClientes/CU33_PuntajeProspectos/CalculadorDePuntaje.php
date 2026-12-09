<?php

namespace App\Modules\CrmGestionClientes\CU33_PuntajeProspectos;

/**
 * CU33: reglas del puntaje de un prospecto (0 a 100). Es una función pura: recibe cifras y devuelve el puntaje con las razones.
 * No usa IA ni base de datos, así que el resultado es siempre explicable: cada punto viene de una regla de negocio visible.
 *
 *  Regla                                              Puntos
 *  Interés registrado (CU12)                          +10 por propiedad (máximo 20)
 *  Visita programada o reagendada (CU14/CU15)         +10
 *  Visita realizada (CU17)                            +15
 *  Reserva vigente (CU26)                             +30
 *  Seguimiento "En negociación" (CU13)                +15
 *  Seguimiento "Contactado" (CU13)                    +5
 *  Contactos registrados (CU18)                       +3 por contacto (máximo 9)
 *  Última actividad en los últimos 7 días             +15
 *  Última actividad entre 8 y 30 días                 +8
 *  El total se limita a 100.
 *
 * Nivel: Caliente (60 o más), Tibio (30 a 59), Frío (menos de 30).
 * Sin puntaje: prospectos Cerrados, Descartados o inactivos (ya no requieren seguimiento comercial).
 */
class CalculadorDePuntaje
{
    public const CALIENTE = 60;
    public const TIBIO = 30;

    // Los mismos valores de Cliente::CERRADO, DESCARTADO, EN_NEGOCIACION y CONTACTADO (aquí son texto para que la clase no dependa de Laravel).
    private const SIN_PUNTAJE = ['CERRADO', 'DESCARTADO'];

    public const NIVELES = ['caliente' => 'Caliente', 'tibio' => 'Tibio', 'frio' => 'Frío'];

    /**
     * @param array{
     *   estadoseguimiento?: string, activo?: bool, intereses?: int, visitas_activas?: int, visitas_realizadas?: int,
     *   reservas_vigentes?: int, seguimientos?: int, dias_ultima_actividad?: int|null
     * } $datos
     *
     * @return array{puntuado: bool, puntaje: int|null, nivel: string|null, clave: string|null, razones: array<int, array{0: int, 1: string}>}
     */
    public static function calcular(array $datos): array
    {
        $estado = (string) ($datos['estadoseguimiento'] ?? 'NUEVO');

        if (in_array($estado, self::SIN_PUNTAJE, true) || ! ($datos['activo'] ?? true)) {
            return ['puntuado' => false, 'puntaje' => null, 'nivel' => null, 'clave' => null, 'razones' => []];
        }

        $intereses = max(0, (int) ($datos['intereses'] ?? 0));
        $activas = max(0, (int) ($datos['visitas_activas'] ?? 0));
        $realizadas = max(0, (int) ($datos['visitas_realizadas'] ?? 0));
        $reservas = max(0, (int) ($datos['reservas_vigentes'] ?? 0));
        $contactos = max(0, (int) ($datos['seguimientos'] ?? 0));
        $dias = $datos['dias_ultima_actividad'] ?? null;

        $razones = [];
        $suma = function (int $puntos, string $texto) use (&$razones): void {
            if ($puntos > 0) {
                $razones[] = [$puntos, $texto];
            }
        };

        $suma(min(20, 10 * $intereses), $intereses === 1 ? 'Interés en 1 propiedad' : "Interés en {$intereses} propiedades");
        $suma($activas > 0 ? 10 : 0, 'Tiene una visita programada');
        $suma($realizadas > 0 ? 15 : 0, 'Ya visitó una propiedad');
        $suma($reservas > 0 ? 30 : 0, 'Tiene una reserva vigente');
        $suma($estado === 'EN_NEGOCIACION' ? 15 : ($estado === 'CONTACTADO' ? 5 : 0), $estado === 'EN_NEGOCIACION' ? 'Está en negociación' : 'Ya fue contactado');
        $suma(min(9, 3 * $contactos), $contactos === 1 ? '1 contacto registrado' : "{$contactos} contactos registrados");

        if ($dias !== null) {
            $suma($dias <= 7 ? 15 : ($dias <= 30 ? 8 : 0), $dias <= 7 ? 'Actividad en los últimos 7 días' : 'Actividad en los últimos 30 días');
        }

        $puntaje = min(100, array_sum(array_column($razones, 0)));
        $clave = $puntaje >= self::CALIENTE ? 'caliente' : ($puntaje >= self::TIBIO ? 'tibio' : 'frio');

        return ['puntuado' => true, 'puntaje' => $puntaje, 'nivel' => self::NIVELES[$clave], 'clave' => $clave, 'razones' => $razones];
    }
}
