<?php

namespace App\Modules\CrmGestionClientes\CU33_PuntajeProspectos;

use App\Models\Cliente;
use App\Models\Reserva;
use App\Models\Visita;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * CU33: arma las cifras de un prospecto desde la base y las pasa al CalculadorDePuntaje.
 * Las cifras se traen con la misma consulta de la lista (conteos y fecha máxima), sin una consulta por prospecto.
 */
class PuntajeDeProspecto
{
    /** Conteos que necesita el puntaje (se usan en la lista y en el detalle). */
    private static function conteos(): array
    {
        return [
            'intereses',
            'seguimientos',
            'visitas as visitas_activas_count' => fn ($q) => $q->whereIn('estado', Visita::ACTIVAS),
            'visitas as visitas_realizadas_count' => fn ($q) => $q->where('estado', Visita::REALIZADA),
            'reservas as reservas_vigentes_count' => fn ($q) => $q->where('estado', Reserva::VIGENTE),
        ];
    }

    /** Agrega a una consulta de prospectos las cifras del puntaje. */
    public static function consulta(Builder $consulta): Builder
    {
        return $consulta
            ->withCount(self::conteos())
            ->withMax('seguimientos', 'fechacontacto')
            ->withMax('intereses', 'fecha');
    }

    /** Carga las cifras del puntaje en un prospecto que ya se tiene (detalle). */
    public static function cargar(Cliente $cliente): Cliente
    {
        return $cliente
            ->loadCount(self::conteos())
            ->loadMax('seguimientos', 'fechacontacto')
            ->loadMax('intereses', 'fecha');
    }

    /** Puntaje de un prospecto cargado con consulta() o cargar(). */
    public static function desde(Cliente $cliente, ?Carbon $hoy = null): array
    {
        $hoy ??= Carbon::now('America/La_Paz')->startOfDay();
        $ultima = collect([$cliente->seguimientos_max_fechacontacto, $cliente->intereses_max_fecha])
            ->filter()
            ->map(fn ($fecha) => Carbon::parse($fecha, 'America/La_Paz')->startOfDay())
            ->max();

        return CalculadorDePuntaje::calcular([
            'estadoseguimiento' => $cliente->estadoseguimiento,
            'activo' => $cliente->estado === Cliente::ACTIVO,
            'intereses' => (int) $cliente->intereses_count,
            'seguimientos' => (int) $cliente->seguimientos_count,
            'visitas_activas' => (int) $cliente->visitas_activas_count,
            'visitas_realizadas' => (int) $cliente->visitas_realizadas_count,
            'reservas_vigentes' => (int) $cliente->reservas_vigentes_count,
            'dias_ultima_actividad' => $ultima === null ? null : max(0, (int) $ultima->diffInDays($hoy, false)),
        ]);
    }
}
