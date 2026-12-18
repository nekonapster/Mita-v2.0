<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Turno extends Model
{
    use HasFactory;

    public const ESTADO_BORRADOR = 'borrador';
    public const ESTADO_PUBLICADO = 'publicado';
    public const ESTADO_CANCELADO = 'cancelado';

    protected $table = 'turnos';

    protected $fillable = [
        'necesidad_servicio_id',
        'proyecto_id',
        'instalacion_id',
        'actividad_id',
        'categoria_id',
        'fecha',
        'hora_inicio',
        'hora_fin',
        'plazas_necesarias',
        'estado',
        'observaciones',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'hora_inicio' => 'datetime',
            'hora_fin' => 'datetime',
            'plazas_necesarias' => 'integer',
        ];
    }

    public function necesidadServicio(): BelongsTo
    {
        return $this->belongsTo(NecesidadServicio::class, 'necesidad_servicio_id');
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class, 'proyecto_id');
    }

    public function instalacion(): BelongsTo
    {
        return $this->belongsTo(Instalacion::class, 'instalacion_id');
    }

    public function actividad(): BelongsTo
    {
        return $this->belongsTo(Actividad::class, 'actividad_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'categoria_id');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(Asignacion::class, 'turno_id');
    }

    public function asignacionesActivas(): HasMany
    {
        return $this->hasMany(Asignacion::class, 'turno_id')->where('estado', '!=', 'cancelado');
    }

    /**
     * Duración en horas con precisión decimal considerando husos y cambios DST.
     */
    public function duracionHoras(): float
    {
        $inicio = Carbon::parse($this->hora_inicio);
        $fin = Carbon::parse($this->hora_fin);

        return round($inicio->diffInMinutes($fin) / 60, 2);
    }

    public function personalCuadrante(): \Illuminate\Support\Collection
    {
        // Los turnos se almacenan en hora local y los tramos de sustitución en UTC.
        $inicio = Carbon::parse($this->hora_inicio->toDateTimeString(), 'Europe/Madrid')->timestamp;
        $fin = Carbon::parse($this->hora_fin->toDateTimeString(), 'Europe/Madrid')->timestamp;

        $this->loadMissing('asignacionesActivas.empleado.ausencias.sustituciones.tramos.empleado');

        return $this->asignacionesActivas->flatMap(function (Asignacion $asignacion) use ($inicio, $fin) {
            $empleado = $asignacion->empleado;
            $ausencias = $empleado->ausencias->filter(fn (Ausencia $ausencia) =>
                $ausencia->isAprobada()
                && $ausencia->fecha_hora_inicio->timestamp < $fin
                && $ausencia->fecha_hora_fin->timestamp > $inicio
            );

            $tramos = $ausencias->flatMap->sustituciones
                ->filter(fn (Sustitucion $sustitucion) => $sustitucion->turno_id === null || (int) $sustitucion->turno_id === $this->id)
                ->flatMap->tramos
                ->filter(fn (SustitucionTramo $tramo) => $tramo->empleado
                    && $tramo->inicio->timestamp < $fin && $tramo->fin->timestamp > $inicio);

            $limites = [$inicio, $fin];
            foreach ($ausencias as $ausencia) {
                $limites[] = max($inicio, $ausencia->fecha_hora_inicio->timestamp);
                $limites[] = min($fin, $ausencia->fecha_hora_fin->timestamp);
            }
            foreach ($tramos as $tramo) {
                $limites[] = max($inicio, $tramo->inicio->timestamp);
                $limites[] = min($fin, $tramo->fin->timestamp);
            }
            $limites = array_values(array_unique($limites));
            sort($limites);

            $franjas = collect();
            for ($i = 0; $i < count($limites) - 1; $i++) {
                $desde = $limites[$i];
                $hasta = $limites[$i + 1];
                $ausente = $ausencias->contains(fn (Ausencia $ausencia) =>
                    $ausencia->fecha_hora_inicio->timestamp < $hasta
                    && $ausencia->fecha_hora_fin->timestamp > $desde
                );
                $sustitutos = $tramos->filter(fn (SustitucionTramo $tramo) =>
                    $tramo->inicio->timestamp <= $desde && $tramo->fin->timestamp >= $hasta
                )->pluck('empleado')->unique('id');

                $personal = $ausente ? $sustitutos : collect([$empleado]);
                if ($personal->isEmpty()) {
                    $personal = collect([null]);
                }

                foreach ($personal as $persona) {
                    $franjas->push([
                        'empleado_id' => $persona?->id,
                        'nombre' => $persona?->nombre_completo ?? 'Sin cubrir',
                        'inicio' => $desde,
                        'fin' => $hasta,
                        'horario' => Carbon::createFromTimestamp($desde, 'Europe/Madrid')->format('H:i')
                            .' – '.Carbon::createFromTimestamp($hasta, 'Europe/Madrid')->format('H:i'),
                        'sustituto' => $ausente && $persona !== null,
                        'conflicto' => $persona === null || $personal->count() > 1
                            || ($asignacion->tiene_conflicto && ($ausencias->isEmpty() || ! str_starts_with($asignacion->motivo_conflicto ?? '', 'Ausencia aprobada sobrevenida'))),
                        'asignacion_id' => $asignacion->id,
                    ]);
                }
            }

            return $franjas;
        });
    }

    public function franjasEmpleadoCuadrante(int $empleadoId): \Illuminate\Support\Collection
    {
        $franjas = $this->personalCuadrante();
        $asignaciones = $this->asignacionesActivas->where('empleado_id', $empleadoId)->pluck('id');

        return $franjas->whereIn('asignacion_id', $asignaciones);
    }

    public function estadoCoberturaCuadrante(): string
    {
        if ($this->estado === self::ESTADO_CANCELADO) {
            return 'cancelado';
        }

        if ($this->personalCuadrante()->contains('conflicto', true)) {
            return 'con_conflicto';
        }

        return match (true) {
            $this->asignacionesActivas->isEmpty() => 'sin_cubrir',
            $this->asignacionesActivas->count() < $this->plazas_necesarias => 'parcialmente_cubierto',
            default => 'cubierto',
        };
    }

    public function plazasAsignadas(): int
    {
        return $this->asignacionesActivas()->count();
    }

    public function plazasDisponibles(): int
    {
        return max(0, $this->plazas_necesarias - $this->plazasAsignadas());
    }

    /**
     * Determina el estado de cobertura del turno:
     * - cancelado
     * - con_conflicto
     * - sin_cubrir
     * - parcialmente_cubierto
     * - cubierto
     */
    public function estadoCobertura(): string
    {
        if ($this->estado === self::ESTADO_CANCELADO) {
            return 'cancelado';
        }

        // Comprobar si alguna asignación activa tiene conflicto
        $hayConflicto = $this->asignacionesActivas()->where('tiene_conflicto', true)->exists();
        if ($hayConflicto) {
            return 'con_conflicto';
        }

        $asignadas = $this->plazasAsignadas();

        if ($asignadas === 0) {
            return 'sin_cubrir';
        }

        if ($asignadas < $this->plazas_necesarias) {
            return 'parcialmente_cubierto';
        }

        return 'cubierto';
    }
}
