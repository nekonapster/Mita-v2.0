<?php

namespace App\Services;

use App\Models\Asignacion;
use App\Models\RegistroHora;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MitaClockPilotImport
{
    public function importar(
        Asignacion $asignacion,
        string $empleadoExterno,
        array $exportacion,
        array $tramosAnteriores = []
    ): RegistroHora {
        $nuevo = $this->medir($asignacion, $empleadoExterno, $exportacion);
        $previos = array_map(fn (array $tramo) => $this->medir($asignacion, $empleadoExterno, $tramo), $tramosAnteriores);

        return DB::transaction(function () use ($asignacion, $nuevo, $previos) {
            $empleado = $asignacion->empleado()->lockForUpdate()->firstOrFail();
            $asignacion = $asignacion->fresh(['turno']);
            $semana = CarbonImmutable::parse($asignacion->turno->fecha)->startOfWeek()->toDateString();

            $this->exigir(
                $asignacion->estado !== Asignacion::ESTADO_CANCELADO
                    && $asignacion->turno->estado === Turno::ESTADO_PUBLICADO
                    && !DB::table('cierres_jornadas')->where('empleado_id', $empleado->id)
                        ->where('semana_inicio', $semana)->exists(),
                'La asignación no está vigente o la semana está cerrada.'
            );

            $parte = RegistroHora::where('asignacion_id', $asignacion->id)->lockForUpdate()->first();
            if (!$parte) {
                return RegistroHora::create([
                    'asignacion_id' => $asignacion->id,
                    'estado' => RegistroHora::ESTADO_PENDIENTE,
                    ...$this->totales([$nuevo]),
                ]);
            }
            if (str_contains($parte->observaciones ?? '', $nuevo['ids'][0])) {
                return $parte;
            }

            $this->exigir($previos !== [], 'La asignación ya tiene un parte de otro origen.');
            $base = $this->totales($previos);
            $this->exigir(
                $parte->estado === RegistroHora::ESTADO_PENDIENTE
                    && $parte->modificado_por === null
                    && $parte->inicio_real->toDateTimeString() === $base['inicio_real']->toDateTimeString()
                    && $parte->fin_real->toDateTimeString() === $base['fin_real']->toDateTimeString()
                    && (int) $parte->descanso_minutos === $base['descanso_minutos']
                    && (float) $parte->horas_computables === $base['horas_computables']
                    && $parte->observaciones === $base['observaciones'],
                'El parte existente ya fue editado o validado. Revisá el tramo adicional antes de ajustar las horas.'
            );

            $parte->update($this->totales([...$previos, $nuevo]));
            return $parte;
        });
    }

    private function medir(Asignacion $asignacion, string $empleadoExterno, array $exportacion): array
    {
        $eventos = $exportacion['events'] ?? [];
        $this->exigir(
            ($exportacion['schema_version'] ?? null) === 'mita-clock.v1'
                && ($exportacion['timezone'] ?? null) === 'UTC'
                && count($eventos) >= 2,
            'Exportacion incompleta o incompatible.'
        );

        $marcas = collect($eventos)->map(function (array $evento) use ($asignacion, $empleadoExterno) {
            $this->exigir(
                ($evento['employee_external_ref'] ?? null) === $empleadoExterno
                    && (string) ($evento['assignment_ref'] ?? '') === (string) $asignacion->id
                    && empty($evento['corrects_event_id']),
                'Evento sin correspondencia o con una correccion pendiente de revisar.'
            );

            $campo = match ($evento['time_source']) {
                'device_declared' => 'device_declared_at_utc',
                'server' => 'received_at_utc',
                default => throw ValidationException::withMessages(['fichajes' => 'Origen temporal desconocido.']),
            };

            return [
                'id' => $evento['event_id'],
                'tipo' => $evento['type'],
                'fecha' => CarbonImmutable::parse($evento[$campo])->utc(),
            ];
        })->sortBy('fecha')->values();

        $inicio = $marcas->first()['fecha'];
        $fin = $marcas->last()['fecha'];
        $this->exigir(
            $marcas->pluck('id')->unique()->count() === $marcas->count()
                && $marcas->first()['tipo'] === 'shift_start'
                && $marcas->last()['tipo'] === 'shift_end'
                && $fin->greaterThan($inicio),
            'Se espera una unica jornada completa.'
        );

        $segundosDescanso = 0;
        $pausas = $marcas->slice(1, -1)->values();
        $this->exigir($pausas->count() % 2 === 0, 'Hay una pausa sin cerrar.');
        foreach ($pausas->chunk(2) as $par) {
            [$entrada, $salida] = $par->values()->all();
            $this->exigir(
                $entrada['tipo'] === 'break_start' && $salida['tipo'] === 'break_end',
                'La secuencia de pausas es incorrecta.'
            );
            $segundosDescanso += $salida['fecha']->getTimestamp() - $entrada['fecha']->getTimestamp();
        }
        return [
            'inicio' => $inicio,
            'fin' => $fin,
            'pausas' => intdiv($segundosDescanso, 60),
            'ids' => $marcas->pluck('id')->all(),
        ];
    }

    private function totales(array $tramos): array
    {
        usort($tramos, fn (array $a, array $b) => $a['inicio'] <=> $b['inicio']);
        $inicio = $tramos[0]['inicio'];
        $fin = $inicio;
        $pausas = 0;
        $minutosTrabajados = 0;
        $ids = [];

        foreach ($tramos as $tramo) {
            $this->exigir($tramo['inicio']->greaterThanOrEqualTo($fin), 'Los tramos se solapan y necesitan revisión.');
            $pausas += (int) $fin->diffInMinutes($tramo['inicio']) + $tramo['pausas'];
            $minutosTrabajados += $tramo['inicio']->diffInMinutes($tramo['fin']) - $tramo['pausas'];
            $fin = $tramo['fin'];
            array_push($ids, ...$tramo['ids']);
        }

        $observaciones = 'Piloto MiTaClock. Eventos: '.implode(', ', $ids);
        if (strlen($observaciones) > 500) {
            $observaciones = 'Piloto MiTaClock. '.count($ids).' eventos guardados en la bandeja de fichajes. Huella: '
                .hash('sha256', implode(',', $ids));
        }

        return [
            'inicio_real' => $inicio,
            'fin_real' => $fin,
            'descanso_minutos' => $pausas,
            'horas_computables' => round($minutosTrabajados / 60, 2),
            'observaciones' => $observaciones,
        ];
    }

    private function exigir(bool $condicion, string $mensaje): void
    {
        if (!$condicion) {
            throw ValidationException::withMessages(['fichajes' => $mensaje]);
        }
    }
}
