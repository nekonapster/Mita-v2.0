<?php

namespace App\Services;

use App\Models\Contrato;
use App\Models\Empleado;
use App\Models\Ausencia;
use App\Models\Sustitucion;
use App\Models\SustitucionTramo;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class JornadaSemanalService
{
    public function calcular(Empleado $empleado, string $lunes): array
    {
        $inicio = Carbon::parse($lunes)->startOfWeek();
        $fin = $inicio->copy()->endOfWeek();

        $contrato = Contrato::query()
            ->where('empleado_id', $empleado->id)
            ->whereDate('fecha_inicio', '<=', $inicio->toDateString())
            ->where(function ($query) use ($fin) {
                $query->whereNull('fecha_fin')
                    ->orWhereDate('fecha_fin', '>=', $fin->toDateString());
            })
            ->orderByDesc('fecha_inicio')
            ->first();

        $resumen = (new EmployeeHoursSummaryService())->calcular(
            $empleado,
            $inicio->toDateString(),
            $fin->toDateString()
        );

        $jornadaContractual = $contrato
            ? (float) $contrato->jornada_semanal_horas
            : 0.0;

        $horasValidadas = (float) $resumen['horas_realizadas'];

        [$horasCubiertas, $descuentoBolsa] = $this->ajustesPorSustitucion(
            $empleado,
            Carbon::parse($inicio->toDateString(), 'Europe/Madrid')->utc(),
            Carbon::parse($inicio->toDateString(), 'Europe/Madrid')->addWeek()->utc(),
        );

        return [
            'jornada_contractual' => $jornadaContractual,
            'horas_validadas' => $horasValidadas,
            'horas_ausencia_cubiertas_empresa' => $horasCubiertas,
            'horas_descuento_bolsa_sustitucion' => $descuentoBolsa,
            'diferencia_semanal' => round(
                $horasValidadas + $horasCubiertas - $jornadaContractual - $descuentoBolsa,
                2
            ),
        ];
    }

    public function calcularAcumulado(
        Empleado $empleado,
        string $desde,
        string $hasta,
        float $saldoInicial = 0
    ): array {
        $inicio = Carbon::parse($desde)->startOfWeek();
        $fin = Carbon::parse($hasta)->endOfWeek();

        $cierres = DB::table('cierres_jornadas')
            ->where('empleado_id', $empleado->id)
            ->whereBetween('semana_inicio', [$inicio->toDateString(), $fin->toDateString()])
            ->pluck('datos_consolidados', 'semana_inicio');

        $saldo = $saldoInicial;
        $semanas = [];

        while ($inicio->lte($fin)) {
            $semana = $inicio->toDateString();
            $resultado = $cierres->has($semana)
                ? json_decode($cierres->get($semana), true, 512, JSON_THROW_ON_ERROR)
                : $this->calcular($empleado, $semana);

            $saldo = round(
                $saldo + $resultado['diferencia_semanal'],
                2
            );

            $semanas[] = array_merge($resultado, [
                'semana_inicio' => $inicio->toDateString(),
                'semana_fin' => $inicio->copy()->endOfWeek()->toDateString(),
                'saldo_acumulado' => $saldo,
            ]);

            $inicio->addWeek();
        }

        return [
            'saldo_inicial' => $saldoInicial,
            'semanas' => $semanas,
            'saldo_final' => $saldo,
        ];
    }

    private function ajustesPorSustitucion(Empleado $empleado, Carbon $inicio, Carbon $fin): array
    {
        $modalidadesEmpresa = [Sustitucion::PAGO_EMPRESA, Sustitucion::PAGO_EMPRESA_DESCUENTO_HORAS];
        $tramos = SustitucionTramo::query()
            ->where('inicio', '<', $fin)
            ->where('fin', '>', $inicio)
            ->whereHas('sustitucion', fn ($query) => $query
                ->whereIn('modalidad_pago', $modalidadesEmpresa)
                ->whereHas('ausencia', fn ($ausencias) => $ausencias
                    ->where('empleado_id', $empleado->id)
                    ->where('estado', Ausencia::ESTADO_APROBADA)))
            ->with('sustitucion')
            ->orderBy('inicio')
            ->get();

        $finCubierto = $finDescuento = $inicio->timestamp;
        $segundosCubiertos = $segundosDescuento = 0;

        foreach ($tramos as $tramo) {
            $desde = max($inicio->timestamp, $tramo->inicio->timestamp);
            $hasta = min($fin->timestamp, $tramo->fin->timestamp);

            // Contar cada minuto una vez, aunque varios sustitutos cubran el mismo tramo.
            $segundosCubiertos += max(0, $hasta - max($desde, $finCubierto));
            $finCubierto = max($finCubierto, $hasta);

            if ($tramo->sustitucion->modalidad_pago === Sustitucion::PAGO_EMPRESA_DESCUENTO_HORAS) {
                $segundosDescuento += max(0, $hasta - max($desde, $finDescuento));
                $finDescuento = max($finDescuento, $hasta);
            }
        }

        return [$segundosCubiertos / 3600, $segundosDescuento / 3600];
    }
}
