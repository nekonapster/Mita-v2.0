<?php

namespace App\Services;

use App\Models\Contrato;
use App\Models\Empleado;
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

        return [
            'jornada_contractual' => $jornadaContractual,
            'horas_validadas' => $horasValidadas,
            'diferencia_semanal' => round(
                $horasValidadas - $jornadaContractual,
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

        $saldo = $saldoInicial;
        $semanas = [];

        while ($inicio->lte($fin)) {
            $resultado = $this->calcular(
                $empleado,
                $inicio->toDateString()
            );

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
}
