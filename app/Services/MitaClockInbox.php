<?php

namespace App\Services;

use App\Models\Asignacion;
use App\Models\Turno;
use App\Models\MitaClockEvent;
use App\Models\RegistroHora;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MitaClockInbox
{
    public function __construct(private MitaClockPilotImport $importador) {}

    public function traer(): array
    {
        $url = config('services.mitaclock.url');
        $clave = config('services.mitaclock.key');
        $this->exigir($url && $clave, 'Configurá la conexión con MiTaClock antes de importar.');

        $http = Http::baseUrl($url)->acceptJson()->withHeaders(['X-MiTa-Api-Key' => $clave])
            ->withoutRedirecting()->connectTimeout(3)->timeout(10);
        $nuevos = 0;
        $cursor = null;

        do {
            $respuesta = $http->get('/api/mita/v1/events', array_filter([
                'limit' => 250,
                'after' => $cursor,
            ]))->throw()->json();
            $this->exigir(
                is_array($respuesta) && ($respuesta['schema_version'] ?? null) === 'mita-clock.v1'
                    && is_array($respuesta['events'] ?? null),
                'MiTaClock devolvió una respuesta de fichajes inválida.'
            );

            $nuevos += DB::transaction(function () use ($respuesta) {
                $guardados = 0;
                foreach ($respuesta['events'] as $evento) {
                    $this->exigir(
                        is_array($evento) && Str::isUuid($evento['event_id'] ?? '')
                            && Str::isUuid($evento['employee_id'] ?? ''),
                        'MiTaClock devolvió un identificador de fichaje inválido.'
                    );
                    $campo = ($evento['time_source'] ?? null) === 'device_declared'
                        ? 'device_declared_at_utc' : 'received_at_utc';
                    $this->exigir(!empty($evento[$campo]), 'MiTaClock devolvió un fichaje sin hora.');
                    $registro = MitaClockEvent::firstOrCreate(['id' => $evento['event_id']], [
                        'clock_employee_id' => $evento['employee_id'],
                        'occurred_at' => CarbonImmutable::parse($evento[$campo])->utc()->format('Y-m-d H:i:s.u'),
                        'payload' => $evento,
                    ]);
                    $guardados += (int) $registro->wasRecentlyCreated;
                    $solicitud = $evento['approved_shift_request_id'] ?? null;
                    if (Str::isUuid($solicitud ?? '') && !isset($registro->payload['approved_shift_request_id'])) {
                        $registro->update(['payload' => [...$registro->payload, 'approved_shift_request_id' => $solicitud]]);
                    }
                }

                return $guardados;
            });

            $siguiente = $respuesta['next_cursor'] ?? null;
            $this->exigir($siguiente === null || (is_string($siguiente) && $siguiente !== $cursor), 'Paginación inválida.');
            $cursor = $siguiente;
        } while ($cursor !== null);

        $partes = 0;
        foreach ($this->sesiones()->reverse() as $sesion) {
            if (!$sesion['completa'] || $sesion['requiere_revision']) {
                continue;
            }

            $asignacion = $sesion['asignacion'] ?? $this->coincidenciaUnica($sesion);
            if (!$asignacion) {
                continue;
            }

            try {
                $this->vincular($sesion['inicio']->id, (int) $asignacion);
                $partes++;
            } catch (ValidationException | ModelNotFoundException) {
                // El fichaje ya está en la bandeja para que RR. HH. lo revise.
            }
        }

        return ['eventos' => $nuevos, 'partes' => $partes];
    }

    public function sesiones(bool $incluirVinculadas = false): Collection
    {
        $pendientes = collect();

        foreach (MitaClockEvent::orderBy('occurred_at')->orderBy('id')->get()->groupBy('clock_employee_id') as $eventos) {
            [$corregidos, $eventos] = $eventos->partition(fn (MitaClockEvent $evento) =>
                ($evento->payload['source'] ?? null) === 'admin'
                && Str::isUuid($evento->payload['approved_shift_request_id'] ?? '')
            );
            foreach ($corregidos->groupBy('payload.approved_shift_request_id') as $marcas) {
                if (!$incluirVinculadas && $marcas->first()->registro_hora_id !== null) {
                    continue;
                }

                $completa = $marcas->pluck('payload.type')->all() === ['shift_start', 'shift_end']
                    && $marcas->first()->occurred_at < $marcas->last()->occurred_at;
                $pendientes->push($this->resumen($marcas, $completa, !$completa));
            }

            $sesion = collect();
            foreach ($eventos as $evento) {
                $tipo = $evento->payload['type'] ?? null;
                if (($evento->payload['source'] ?? null) !== 'employee') {
                    if ($evento->registro_hora_id === null) {
                        $pendientes->push($this->resumen(collect([$evento]), false, true));
                    }
                    continue;
                }

                if ($tipo === 'shift_start' && $sesion->isNotEmpty()) {
                    $pendientes->push($this->resumen($sesion, false));
                    $sesion = collect();
                }

                $sesion->push($evento);
                if ($tipo === 'shift_end') {
                    if ($incluirVinculadas || $sesion->first()->registro_hora_id === null) {
                        $pendientes->push($this->resumen($sesion, $sesion->first()->payload['type'] === 'shift_start'));
                    }
                    $sesion = collect();
                }
            }

            if ($sesion->isNotEmpty() && $sesion->first()->registro_hora_id === null) {
                $pendientes->push($this->resumen($sesion, false));
            }
        }

        $asignaciones = Asignacion::with(['empleado', 'turno'])
            ->whereIn('id', $pendientes->pluck('asignacion')->filter()->unique())
            ->where('estado', '!=', Asignacion::ESTADO_CANCELADO)
            ->whereHas('turno', fn ($query) => $query->where('estado', Turno::ESTADO_PUBLICADO))
            ->get()->keyBy('id');

        $pendientes->transform(function (array $sesion) use ($asignaciones) {
            $asignacion = $asignaciones->get($sesion['asignacion']);
            if ($asignacion === null || !$sesion['referencia']
                || $asignacion->empleado->mitaclock_ref !== $sesion['referencia']
                || !$this->coincideFecha($sesion['inicio'], $asignacion->turno)) {
                $sesion['asignacion'] = null;
            }

            return $sesion;
        });

        return $pendientes->sortByDesc(fn (array $sesion) => $sesion['inicio']->occurred_at)->values();
    }

    public function vincular(string $inicioId, int $asignacionId): RegistroHora
    {
        return DB::transaction(function () use ($inicioId, $asignacionId) {
            $inicio = MitaClockEvent::whereKey($inicioId)->lockForUpdate()->firstOrFail();
            $this->exigir($inicio->registro_hora_id === null, 'Esta jornada ya está vinculada.');
            $sesion = $this->sesiones()->first(fn (array $fila) => $fila['inicio']->id === $inicioId);
            $this->exigir($sesion && $sesion['completa'] && !$sesion['requiere_revision'], 'La jornada requiere revisión antes de vincularla.');
            $asignacion = Asignacion::with(['empleado', 'turno'])->findOrFail($asignacionId);
            $ref = $inicio->payload['employee_external_ref'] ?? null;

            $this->exigir(
                $ref && $asignacion->empleado->mitaclock_ref === $ref,
                'La asignación no pertenece al empleado de MiTaClock. Revisá su referencia en Empleados y Fichas.'
            );

            $this->exigir(
                $this->coincideFecha($inicio, $asignacion->turno),
                'La fecha del fichaje no coincide con la asignación.'
            );

            $asignacion->empleado()->lockForUpdate()->firstOrFail();
            $parteExistente = $asignacion->registroHora()->lockForUpdate()->first();
            if ($parteExistente
                && isset($inicio->payload['approved_shift_request_id'])
                && $parteExistente->estado === RegistroHora::ESTADO_VALIDADO
                && (int) $parteExistente->descanso_minutos === 0) {
                $zonaParte = str_starts_with($parteExistente->observaciones ?? '', 'Piloto MiTaClock. ')
                    ? 'UTC' : 'Europe/Madrid';
                $coincide = CarbonImmutable::parse($parteExistente->inicio_real->toDateTimeString(), $zonaParte)
                    ->equalTo(CarbonImmutable::parse($inicio->occurred_at, 'UTC'))
                    && CarbonImmutable::parse($parteExistente->fin_real->toDateTimeString(), $zonaParte)
                        ->equalTo(CarbonImmutable::parse($sesion['fin']->occurred_at, 'UTC'));
                if ($coincide) {
                    $inicio->update(['registro_hora_id' => $parteExistente->id]);

                    return $parteExistente;
                }
            }
            $tramosAnteriores = $parteExistente
                ? $this->sesiones(true)
                    ->filter(fn (array $fila) => (int) $fila['inicio']->registro_hora_id === $parteExistente->id)
                    ->map(fn (array $fila) => $this->exportacion($fila, $asignacion, $ref))->all()
                : [];

            $parte = $this->importador->importar(
                $asignacion, $ref, $this->exportacion($sesion, $asignacion, $ref), $tramosAnteriores
            );
            $inicio->update(['registro_hora_id' => $parte->id]);

            return $parte;
        });
    }

    private function coincideFecha(MitaClockEvent $inicio, Turno $turno): bool
    {
        $fechaLocal = CarbonImmutable::parse($inicio->occurred_at, 'UTC')->tz('Europe/Madrid')->toDateString();

        return $fechaLocal === $turno->fecha->toDateString()
            || $fechaLocal === $turno->hora_fin->copy()->tz('Europe/Madrid')->toDateString();
    }

    private function coincidenciaUnica(array $sesion): ?int
    {
        $hora = CarbonImmutable::parse($sesion['inicio']->occurred_at, 'UTC');
        if (isset($sesion['inicio']->payload['approved_shift_request_id'])) {
            $inicioLocal = $hora->tz('Europe/Madrid');
            $finLocal = CarbonImmutable::parse($sesion['fin']->occurred_at, 'UTC')->tz('Europe/Madrid');
            $ids = Asignacion::where('estado', '!=', Asignacion::ESTADO_CANCELADO)
                ->whereHas('empleado', fn ($query) => $query->where('activo', true)
                    ->whereNotNull('mitaclock_ref')->where('mitaclock_ref', $sesion['referencia']))
                ->whereHas('turno', fn ($query) => $query->where('estado', Turno::ESTADO_PUBLICADO)
                    ->where('hora_inicio', $inicioLocal->toDateTimeString())
                    ->where('hora_fin', $finLocal->toDateTimeString()))
                ->limit(2)->pluck('id');

            return $ids->count() === 1 ? (int) $ids->first() : null;
        }
        $asignaciones = Asignacion::where('estado', '!=', Asignacion::ESTADO_CANCELADO)
            ->whereHas('empleado', fn ($query) => $query->where('activo', true)
                ->whereNotNull('mitaclock_ref')->where('mitaclock_ref', $sesion['referencia']))
            ->whereHas('turno', fn ($query) => $query->where('estado', Turno::ESTADO_PUBLICADO)
                ->where('hora_inicio', '<=', $hora->addHour())
                ->where('hora_fin', '>', $hora))
            ->limit(2)->pluck('id');

        return $asignaciones->count() === 1 ? (int) $asignaciones->first() : null;
    }

    private function exportacion(array $sesion, Asignacion $asignacion, string $ref): array
    {
        $eventos = $sesion['eventos']->map(function (MitaClockEvent $evento) use ($asignacion, $ref) {
            $datos = $evento->payload;
            $this->exigir($datos['employee_external_ref'] === $ref, 'Hay fichajes con referencias de empleado distintas.');
            $datos['assignment_ref'] = (string) $asignacion->id;

            return $datos;
        })->all();

        return ['schema_version' => 'mita-clock.v1', 'timezone' => 'UTC', 'events' => $eventos];
    }

    private function resumen(Collection $eventos, bool $completa, bool $requiereRevision = false): array
    {
        $inicio = $eventos->first();
        $ref = filter_var($inicio->payload['assignment_ref'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $refs = $eventos->pluck('payload.assignment_ref')->filter()->unique();

        return [
            'inicio' => $inicio,
            'fin' => $completa ? $eventos->last() : null,
            'asignacion' => $ref ?: null,
            'referencia' => $inicio->payload['employee_external_ref'] ?? null,
            'eventos' => $eventos,
            'completa' => $completa,
            'requiere_revision' => $requiereRevision || $refs->count() > 1,
        ];
    }

    private function exigir(bool $condicion, string $mensaje): void
    {
        if (!$condicion) {
            throw ValidationException::withMessages(['importacion' => $mensaje]);
        }
    }
}
