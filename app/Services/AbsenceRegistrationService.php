<?php

namespace App\Services;

use App\Models\Ausencia;
use App\Models\Asignacion;
use App\Models\Empleado;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AbsenceRegistrationService
{
    public function resolver(int $id, bool $aprobar): string
    {
        Gate::authorize('resolverAusencias');

        return DB::transaction(function () use ($id, $aprobar) {
            $ausencia = Ausencia::findOrFail($id);
            Empleado::whereKey($ausencia->empleado_id)->lockForUpdate()->firstOrFail();
            $ausencia = Ausencia::whereKey($id)->lockForUpdate()->firstOrFail();

            if (! $ausencia->isPendiente()) {
                return 'Esta solicitud ya fue resuelta.';
            }

            $ausencia->update([
                'estado' => $aprobar ? Ausencia::ESTADO_APROBADA : Ausencia::ESTADO_RECHAZADA,
                'aprobado_por' => auth()->id(),
                'aprobado_en' => now(),
            ]);

            if (! $aprobar) {
                return 'Solicitud de ausencia rechazada.';
            }

            $conflictos = app(ShiftAssignmentValidator::class)->marcarConflictosPorAusencia($ausencia);

            return $conflictos > 0
                ? "Ausencia aprobada. Revisá la cobertura de los {$conflictos} turnos afectados en el cuadrante."
                : 'Ausencia aprobada.';
        });
    }

    public function eliminar(Ausencia $ausencia): void
    {
        DB::transaction(function () use ($ausencia) {
            Empleado::whereKey($ausencia->empleado_id)->lockForUpdate()->firstOrFail();
            $ausencia = Ausencia::whereKey($ausencia->id)->lockForUpdate()->firstOrFail();
            $empleadoId = $ausencia->empleado_id;
            $inicio = $ausencia->fecha_hora_inicio->copy()->timezone('Europe/Madrid');
            $fin = $ausencia->fecha_hora_fin->copy()->timezone('Europe/Madrid');

            // Los tramos se eliminan por la clave foránea de la sustitución.
            $ausencia->sustituciones()->delete();
            $ausencia->delete();

            $asignaciones = Asignacion::where('empleado_id', $empleadoId)
                ->where('tiene_conflicto', true)
                ->where('motivo_conflicto', 'like', '%Ausencia aprobada sobrevenida%')
                ->whereHas('turno', fn ($query) => $query
                    ->where('hora_inicio', '<', $fin)
                    ->where('hora_fin', '>', $inicio))
                ->with('turno')
                ->get();

            foreach ($asignaciones as $asignacion) {
                $otraAusencia = Ausencia::where('empleado_id', $empleadoId)
                    ->where('estado', Ausencia::ESTADO_APROBADA)
                    ->where('fecha_hora_inicio', '<', Carbon::parse($asignacion->turno->hora_fin->toDateTimeString(), 'Europe/Madrid')->utc())
                    ->where('fecha_hora_fin', '>', Carbon::parse($asignacion->turno->hora_inicio->toDateTimeString(), 'Europe/Madrid')->utc())
                    ->exists();

                if (! $otraAusencia) {
                    $asignacion->update(['tiene_conflicto' => false, 'motivo_conflicto' => null]);
                }
            }
        });
    }

    public function overlapping(int $empleadoId, Carbon $inicio, Carbon $fin): Collection
    {
        return Ausencia::where('empleado_id', $empleadoId)
            ->whereIn('estado', [Ausencia::ESTADO_PENDIENTE, Ausencia::ESTADO_APROBADA])
            ->where('fecha_hora_inicio', '<', $fin)
            ->where('fecha_hora_fin', '>', $inicio)
            ->get();
    }

    public function registrar(array $datos, string $campoError): Ausencia
    {
        $datos['fecha_hora_inicio'] = Carbon::parse($datos['fecha_hora_inicio'], 'Europe/Madrid')->utc();
        $datos['fecha_hora_fin'] = Carbon::parse($datos['fecha_hora_fin'], 'Europe/Madrid')->utc();

        return DB::transaction(function () use ($datos, $campoError) {
            Empleado::whereKey($datos['empleado_id'])->lockForUpdate()->firstOrFail();

            if ($this->overlapping($datos['empleado_id'], $datos['fecha_hora_inicio'], $datos['fecha_hora_fin'])->isNotEmpty()) {
                throw ValidationException::withMessages([
                    $campoError => 'Ya existe una ausencia pendiente o aprobada que coincide con este período. Revisá la solicitud existente.',
                ]);
            }

            return Ausencia::create($datos);
        });
    }
}
