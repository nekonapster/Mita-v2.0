<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\RegistroHora;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JornadaClosingService
{
    public function cerrarSemana(
        Empleado $empleado,
        string $semanaInicio,
        User $usuario
    ): object {
        // El responsable debe ser el usuario autenticado.
        if (!Auth::check() || Auth::id() !== $usuario->id) {
            throw new AuthorizationException(
                'El responsable debe ser el usuario autenticado.'
            );
        }

        // Solo Superadmin, Administrador y RR. HH.
        if (
            !$usuario->isAdmin()
            && !$usuario->hasRole(Role::RRHH)
        ) {
            throw new AuthorizationException(
                'No tienes permisos para cerrar jornadas.'
            );
        }

        // La semana debe comenzar un lunes.
        try {
            $inicio = Carbon::createFromFormat('!Y-m-d', $semanaInicio);

            if (
                !$inicio
                || $inicio->format('Y-m-d') !== $semanaInicio
                || !$inicio->isMonday()
            ) {
                throw new \InvalidArgumentException();
            }
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'semana' => 'La fecha debe ser un lunes válido.',
            ]);
        }

        $fin = $inicio->copy()->endOfWeek();

        if ($fin->isFuture()) {
            throw ValidationException::withMessages([
                'semana' => 'No se puede cerrar una semana que no ha terminado.',
            ]);
        }

        return DB::transaction(function () use (
            $empleado,
            $semanaInicio,
            $inicio,
            $fin,
            $usuario
        ) {
            // Serializar cierres del mismo empleado.
            Empleado::query()
                ->whereKey($empleado->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existente = DB::table('cierres_jornadas')
                ->where('empleado_id', $empleado->id)
                ->where('semana_inicio', $semanaInicio)
                ->exists();

            if ($existente) {
                throw ValidationException::withMessages([
                    'semana' => 'Esta semana ya está cerrada.',
                ]);
            }

            // No consolidar horas pendientes de revisión.
            $pendientes = RegistroHora::query()
                ->where('estado', RegistroHora::ESTADO_PENDIENTE)
                ->whereHas('asignacion', function ($query) use ($empleado) {
                    $query->where('empleado_id', $empleado->id)
                        ->where('estado', '!=', 'cancelado');
                })
                ->whereHas('asignacion.turno', function ($query) use ($inicio, $fin) {
                    $query->whereBetween('fecha', [
                        $inicio->toDateString(),
                        $fin->toDateString(),
                    ]);
                })
                ->exists();

            if ($pendientes) {
                throw ValidationException::withMessages([
                    'semana' => 'Existen horas pendientes de validación.',
                ]);
            }

            // Obtener el cálculo semanal.
            $datos = app(JornadaSemanalService::class)
                ->calcular($empleado, $semanaInicio);

            // Obtener las horas planificadas y pendientes.
            $resumen = app(EmployeeHoursSummaryService::class)
                ->calcular(
                    $empleado,
                    $inicio->toDateString(),
                    $fin->toDateString()
                );

            // Incorporarlas a la fotografía histórica del cierre.
            $datos['horas_planificadas'] = (float) $resumen['horas_planificadas'];
            $datos['horas_pendientes'] = (float) $resumen['horas_pendientes'];
            $datos['detalle_diario'] = app(JornadaSemanalService::class)->detalleDiario($empleado, $semanaInicio);

            $id = DB::table('cierres_jornadas')->insertGetId([
                'empleado_id' => $empleado->id,
                'semana_inicio' => $semanaInicio,
                'datos_consolidados' => json_encode(
                    $datos,
                    JSON_THROW_ON_ERROR
                ),
                'cerrado_por' => $usuario->id,
                'cerrado_en' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return DB::table('cierres_jornadas')
                ->where('id', $id)
                ->first();
        });
    }
}
