<?php

namespace App\Services;

use App\Models\Proyecto;
use App\Models\RegistroHora;
use App\Models\TarifaFacturacion;
use App\Models\Turno;
use Carbon\Carbon;
use InvalidArgumentException;

class ServiceReportService
{
    public function obtenerInformeServicios(
        Proyecto $proyecto,
        Carbon|string $desde,
        Carbon|string $hasta,
        ?int $instalacionId = null,
        ?int $actividadId = null
    ): array {
        $inicio = Carbon::parse($desde)->startOfDay();
        $fin = Carbon::parse($hasta)->startOfDay();

        if ($inicio->greaterThan($fin)) {
            throw new InvalidArgumentException(
                'La fecha inicial no puede ser posterior a la final.'
            );
        }

        $turnos = Turno::query()
            ->where('proyecto_id', $proyecto->id)
            ->where('estado', Turno::ESTADO_PUBLICADO)
            ->whereDate('fecha', '>=', $inicio->toDateString())
            ->whereDate('fecha', '<=', $fin->toDateString())
            ->when(
                $instalacionId !== null,
                fn($query) => $query->where('instalacion_id', $instalacionId)
            )
            ->when(
                $actividadId !== null,
                fn($query) => $query->where('actividad_id', $actividadId)
            )
            ->with([
                'asignacionesActivas.registroHora',
                'asignacionesActivas.empleado',
                'instalacion',
                'actividad',
                'categoria',
            ])
            ->orderBy('fecha')
            ->orderBy('hora_inicio')
            ->orderBy('id')
            ->get();

        $tarifasPorActividad = TarifaFacturacion::query()
            ->where('proyecto_id', $proyecto->id)
            ->whereDate('fecha_inicio', '<=', $fin->toDateString())
            ->where(function ($query) use ($inicio) {
                $query->whereNull('fecha_fin')
                    ->orWhereDate('fecha_fin', '>=', $inicio->toDateString());
            })
            ->when(
                $actividadId !== null,
                fn($query) => $query->where('actividad_id', $actividadId)
            )
            ->get()
            ->groupBy('actividad_id');

        $plazasRequeridas = (int) $turnos->sum('plazas_necesarias');

        $horasPlanificadas = 0.0;
        $horasRealizadas = 0.0;
        $horasFacturables = 0.0;
        $importeFacturable = 0.0;

        $facturacionIncompleta = false;

        $turnosPrestados = 0;
        $profesionalesIds = [];
        $detalle = [];

        $ahora = now();

        foreach ($turnos as $turno) {

            $horasPlanificadasTurno =
                $turno->duracionHoras() * $turno->plazas_necesarias;

            $registrosValidados = $turno->asignacionesActivas
                ->pluck('registroHora')
                ->filter(
                    fn($registro) =>
                    $this->registroEsComputable(
                        $registro,
                        $turno,
                        $ahora
                    )
                );

            $horasRealizadasTurno = (float) $registrosValidados
                ->sum('horas_computables');

            $asignacionesConPrestacion = $turno->asignacionesActivas
                ->filter(
                    fn($asignacion) =>
                    $this->registroEsComputable(
                        $asignacion->registroHora,
                        $turno,
                        $ahora
                    )
                        && (float) $asignacion->registroHora->horas_computables > 0
                );

            if ($asignacionesConPrestacion->isNotEmpty()) {
                $turnosPrestados++;

                foreach ($asignacionesConPrestacion as $asignacion) {
                    $profesionalesIds[] = $asignacion->empleado_id;
                }
            }

            $facturacionIncompletaTurno =
                $turno->hora_fin->greaterThan($ahora)
                || $turno->asignacionesActivas->count() < $turno->plazas_necesarias
                || $turno->asignacionesActivas->contains(
                    fn($asignacion) =>
                    !$this->registroEsComputable(
                        $asignacion->registroHora,
                        $turno,
                        $ahora
                    )
                );

            $fechaTurno = $turno->fecha->toDateString();

            $tarifa = $tarifasPorActividad
                ->get($turno->actividad_id, collect())
                ->first(
                    fn(TarifaFacturacion $tarifa) =>
                    $tarifa->fecha_inicio->toDateString() <= $fechaTurno
                        && (
                            $tarifa->fecha_fin === null
                            || $tarifa->fecha_fin->toDateString() >= $fechaTurno
                        )
                );

            $horasFacturablesTurno = 0.0;
            $importeFacturableTurno = 0.0;

            if ($tarifa === null) {

                $facturacionIncompletaTurno = true;
            } elseif (
                $tarifa->modalidad === TarifaFacturacion::MODALIDAD_HORAS_REALES
            ) {

                $horasFacturablesTurno = $horasRealizadasTurno;
            } elseif (
                $tarifa->modalidad === TarifaFacturacion::MODALIDAD_HORAS_PLANIFICADAS
            ) {

                if (
                    $asignacionesConPrestacion->count()
                    === $turno->plazas_necesarias
                ) {
                    $horasFacturablesTurno = $horasPlanificadasTurno;
                } else {
                    $facturacionIncompletaTurno = true;
                }
            } else {

                $facturacionIncompletaTurno = true;
            }

            if ($tarifa !== null) {
                $importeFacturableTurno = round(
                    $horasFacturablesTurno * (float) $tarifa->precio_hora,
                    2,
                    PHP_ROUND_HALF_UP
                );
            }

            $horasPlanificadas += $horasPlanificadasTurno;
            $horasRealizadas += $horasRealizadasTurno;
            $horasFacturables += $horasFacturablesTurno;
            $importeFacturable += $importeFacturableTurno;

            $facturacionIncompleta =
                $facturacionIncompleta || $facturacionIncompletaTurno;

            $profesionalesTurno = $turno->asignacionesActivas
                ->map(function ($asignacion) use ($turno, $ahora) {
                    $empleado = $asignacion->empleado;
                    $registro = $asignacion->registroHora;

                    $validado = $this->registroEsComputable(
                        $registro,
                        $turno,
                        $ahora
                    );

                    return [
                        'empleado_id' => $asignacion->empleado_id,
                        'asignacion_id' => $asignacion->id,

                        'nombre_completo' => $empleado !== null
                            ? trim($empleado->nombre . ' ' . $empleado->apellidos)
                            : null,

                        'inicio_real' => $validado
                            ? $registro->inicio_real?->toDateTimeString()
                            : null,

                        'fin_real' => $validado
                            ? $registro->fin_real?->toDateTimeString()
                            : null,

                        'descanso_minutos' => $validado
                            ? (int) $registro->descanso_minutos
                            : null,

                        'horas_realizadas' => $validado
                            ? round((float) $registro->horas_computables, 2)
                            : 0.0,

                        'estado_registro' => $registro?->estado,
                    ];
                })
                ->values()
                ->all();

            $detalle[] = [
                'turno_id' => $turno->id,
                'fecha' => $turno->fecha->toDateString(),

                'instalacion_id' => $turno->instalacion_id,
                'instalacion' => $turno->instalacion?->nombre,

                'actividad_id' => $turno->actividad_id,
                'actividad' => $turno->actividad?->nombre,

                'categoria' => $turno->categoria?->nombre,
                'plazas_requeridas' => $turno->plazas_necesarias,
                'horas_planificadas' => round($horasPlanificadasTurno, 2),
                'horas_realizadas' => round($horasRealizadasTurno, 2),
                'horas_facturables' => round($horasFacturablesTurno, 2),
                'precio_hora' => $tarifa !== null
                    ? (float) $tarifa->precio_hora
                    : null,
                'importe_facturable' => round($importeFacturableTurno, 2),
                'modalidad' => $tarifa?->modalidad,
                'estado_servicio' => $this->determinarEstadoServicio(
                    $turno,
                    $ahora
                ),
                'facturacion_incompleta' => $facturacionIncompletaTurno,
                'profesionales' => $profesionalesTurno,
            ];
        }

        return [
            'turnos_planificados' => $turnos->count(),
            'turnos_prestados' => $turnosPrestados,
            'plazas_requeridas' => $plazasRequeridas,
            'profesionales' => count(array_unique($profesionalesIds)),
            'horas_planificadas' => round($horasPlanificadas, 2),
            'horas_realizadas' => round($horasRealizadas, 2),
            'horas_facturables' => round($horasFacturables, 2),
            'importe_facturable' => round($importeFacturable, 2),
            'facturacion_incompleta' => $facturacionIncompleta,
            'detalle' => $detalle,
            'resumen' => $this->generarResumenAgrupado($detalle),
        ];
    }

    private function determinarEstadoServicio(
        Turno $turno,
        Carbon $ahora
    ): string {
        if ($turno->hora_inicio->greaterThan($ahora)) {
            return 'programado';
        }

        if ($turno->hora_fin->greaterThan($ahora)) {
            return 'en_curso';
        }

        $asignaciones = $turno->asignacionesActivas;

        if ($asignaciones->isEmpty()) {
            return 'sin_cobertura';
        }

        if ($asignaciones->count() < $turno->plazas_necesarias) {
            return 'cobertura_parcial';
        }

        if ($asignaciones->contains(
            fn($asignacion) => $asignacion->registroHora === null
        )) {
            return 'pendiente_registro';
        }

        if ($asignaciones->contains(
            fn($asignacion) =>
            $asignacion->registroHora->estado
                === RegistroHora::ESTADO_PENDIENTE
        )) {
            return 'pendiente_validacion';
        }

        if ($asignaciones->contains(
            fn($asignacion) =>
            !$this->registroEsComputable(
                $asignacion->registroHora,
                $turno,
                $ahora
            )
        )) {
            return 'registro_inconsistente';
        }

        return 'validado';
    }

    private function registroEsComputable(
        ?RegistroHora $registro,
        Turno $turno,
        Carbon $ahora
    ): bool {
        return $registro !== null
            && $registro->estado === RegistroHora::ESTADO_VALIDADO
            && $turno->hora_inicio->lessThanOrEqualTo($ahora)
            && $registro->inicio_real !== null
            && $registro->fin_real !== null
            && $registro->fin_real->lessThanOrEqualTo($ahora);
    }

    private function generarResumenAgrupado(array $detalle): array
    {
        return collect($detalle)
            ->groupBy(fn(array $servicio) => json_encode([
                $servicio['instalacion_id'],
                $servicio['actividad_id'],
            ]))
            ->map(function ($servicios): array {
                $primero = $servicios->first();

                return [
                    'instalacion_id' => $primero['instalacion_id'],

                    'instalacion' => $primero['instalacion'],

                    'actividad_id' => $primero['actividad_id'],

                    'actividad' => $primero['actividad'],

                    'turnos_planificados' => $servicios->count(),

                    'plazas_requeridas' => $servicios
                        ->sum('plazas_requeridas'),

                    'horas_planificadas' => round(
                        $servicios->sum('horas_planificadas'),
                        2
                    ),

                    'horas_realizadas' => round(
                        $servicios->sum('horas_realizadas'),
                        2
                    ),

                    'horas_facturables' => round(
                        $servicios->sum('horas_facturables'),
                        2
                    ),

                    'importe_facturable' => round(
                        $servicios->sum('importe_facturable'),
                        2
                    ),

                    'facturacion_incompleta' => $servicios
                        ->contains('facturacion_incompleta', true),
                ];
            })
            ->sortBy([
                ['instalacion', 'asc'],
                ['actividad', 'asc'],
            ])
            ->values()
            ->all();
    }
}
