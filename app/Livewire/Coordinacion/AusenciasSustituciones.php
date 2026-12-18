<?php

namespace App\Livewire\Coordinacion;

use Livewire\Component;
use App\Models\Empleado;
use App\Models\Ausencia;
use App\Models\Sustitucion;
use App\Models\SustitucionTramo;
use App\Services\AbsenceRegistrationService;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\WithPagination;

class AusenciasSustituciones extends Component
{
    use WithPagination;

    public ?int $ausenciaSeleccionadaId = null;
    public ?int $empleadoAusenteId = null;
    public string $tipoAusencia = 'otro';
    public string $fechaHoraInicio = '';
    public string $fechaHoraFin = '';
    public string $observaciones = '';
    public string $modalidadPago = 'empresa';
    public bool $guardadoCorrectamente = false;
    public ?int $empleadoHistorialFiltro = null;

    public array $sustitutos = [];

    public int $siguienteTramoId = 0;

    public function mount(): void
    {
        if (request()->filled('ausencia')) {
            $this->ausenciaSeleccionadaId = (int) request()->query('ausencia');
            $this->updatedAusenciaSeleccionadaId();
        }
    }

    public function updatedAusenciaSeleccionadaId(): void
    {
        Gate::authorize('registrarSustituciones');
        $this->resetValidation();
        $this->reset(['empleadoAusenteId', 'tipoAusencia', 'fechaHoraInicio', 'fechaHoraFin',
            'observaciones', 'modalidadPago', 'sustitutos', 'siguienteTramoId', 'guardadoCorrectamente']);

        if (! $this->ausenciaSeleccionadaId) {
            return;
        }

        $ausencia = $this->ausenciaConsultable($this->ausenciaSeleccionadaId);
        $this->empleadoAusenteId = $ausencia->empleado_id;
        $this->tipoAusencia = $ausencia->tipo;
        $this->fechaHoraInicio = $ausencia->fecha_hora_inicio->copy()->timezone('Europe/Madrid')->format('Y-m-d\TH:i');
        $this->fechaHoraFin = $ausencia->fecha_hora_fin->copy()->timezone('Europe/Madrid')->format('Y-m-d\TH:i');
        $this->observaciones = $ausencia->observaciones ?? '';

        $sustitucion = $ausencia->sustituciones()->whereNull('turno_id')->first();
        if ($sustitucion) {
            $this->modalidadPago = $sustitucion->modalidad_pago;
            $this->sustitutos = $sustitucion->tramos->map(fn (SustitucionTramo $tramo) => [
                'id' => ++$this->siguienteTramoId,
                'empleado_id' => $tramo->empleado_id,
                'inicio' => $tramo->inicio->copy()->timezone('Europe/Madrid')->format('Y-m-d\TH:i'),
                'fin' => $tramo->fin->copy()->timezone('Europe/Madrid')->format('Y-m-d\TH:i'),
            ])->all();
        }
    }

    private function ausenciaConsultable(int $id): Ausencia
    {
        return Ausencia::whereIn('estado', [Ausencia::ESTADO_PENDIENTE, Ausencia::ESTADO_APROBADA])
            ->findOrFail($id);
    }

    public function gestionarCobertura(int $id): void
    {
        $this->ausenciaSeleccionadaId = $id;
        $this->updatedAusenciaSeleccionadaId();
    }

    public function aprobar(int $id): void
    {
        session()->flash('ausencia_resuelta', app(AbsenceRegistrationService::class)->resolver($id, true));
    }

    public function rechazar(int $id): void
    {
        session()->flash('ausencia_resuelta', app(AbsenceRegistrationService::class)->resolver($id, false));

        if ($this->ausenciaSeleccionadaId === $id) {
            $this->nuevaAusencia();
        }
    }

    public function nuevaAusencia(): void
    {
        $this->ausenciaSeleccionadaId = null;
        $this->updatedAusenciaSeleccionadaId();
    }

    public function agregarSustituto(): void
    {
        $this->sustitutos[] = [
            'id' => ++$this->siguienteTramoId,
            'empleado_id' => '',
            'inicio' => '',
            'fin' => '',
        ];
    }

    public function eliminarSustituto(int $id): void
    {
        $this->sustitutos = array_values(
            array_filter(
                $this->sustitutos,
                fn(array $tramo) => $tramo['id'] !== $id
            )
        );
    }

    public function calcularCobertura(): array
    {
        if (!$this->fechaHoraInicio || !$this->fechaHoraFin) {
            return ['cubiertas' => 0, 'sin_cubrir' => 0];
        }

        try {
            $inicio = \Carbon\Carbon::parse($this->fechaHoraInicio);
            $fin = \Carbon\Carbon::parse($this->fechaHoraFin);

            if ($fin->lessThanOrEqualTo($inicio)) {
                return ['cubiertas' => 0, 'sin_cubrir' => 0];
            }

            $intervalos = [];

            foreach ($this->sustitutos as $tramo) {
                if (empty($tramo['inicio']) || empty($tramo['fin'])) {
                    continue;
                }

                $desde = \Carbon\Carbon::parse($tramo['inicio']);
                $hasta = \Carbon\Carbon::parse($tramo['fin']);

                $desde = $desde->greaterThan($inicio) ? $desde : $inicio;
                $hasta = $hasta->lessThan($fin) ? $hasta : $fin;

                if ($hasta->greaterThan($desde)) {
                    $intervalos[] = [$desde->timestamp, $hasta->timestamp];
                }
            }

            usort($intervalos, fn($a, $b) => $a[0] <=> $b[0]);

            $segundosCubiertos = 0;
            $ultimoFin = null;

            foreach ($intervalos as [$desde, $hasta]) {
                if ($ultimoFin === null || $desde > $ultimoFin) {
                    $segundosCubiertos += $hasta - $desde;
                    $ultimoFin = $hasta;
                } elseif ($hasta > $ultimoFin) {
                    $segundosCubiertos += $hasta - $ultimoFin;
                    $ultimoFin = $hasta;
                }
            }

            $segundosTotales = $fin->timestamp - $inicio->timestamp;

            return [
                'cubiertas' => round($segundosCubiertos / 3600, 2),
                'sin_cubrir' => round(($segundosTotales - $segundosCubiertos) / 3600, 2),
            ];
        } catch (\Exception $e) {
            return ['cubiertas' => 0, 'sin_cubrir' => 0];
        }
    }


    public function guardar(): void
    {
        Gate::authorize('registrarSustituciones');

        if ($this->guardadoCorrectamente) {
            return;
        }

        if ($this->ausenciaSeleccionadaId) {
            $ausencia = $this->ausenciaConsultable($this->ausenciaSeleccionadaId);
            $this->empleadoAusenteId = $ausencia->empleado_id;
            $this->fechaHoraInicio = $ausencia->fecha_hora_inicio->copy()->timezone('Europe/Madrid')->format('Y-m-d\TH:i');
            $this->fechaHoraFin = $ausencia->fecha_hora_fin->copy()->timezone('Europe/Madrid')->format('Y-m-d\TH:i');
            $this->tipoAusencia = $ausencia->tipo;
            $this->observaciones = $ausencia->observaciones ?? '';
        }

        $datos = $this->validate([
            'empleadoAusenteId' => ['required', 'integer', 'exists:empleados,id'],
            'tipoAusencia' => ['required', 'in:vacaciones,baja,permiso,otro'],
            'fechaHoraInicio' => ['required', 'date'],
            'fechaHoraFin' => ['required', 'date', 'after:fechaHoraInicio'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'modalidadPago' => [
                'required',
                'in:empresa,empresa_descuento_horas,monitor_sustituido',
            ],
            'sustitutos' => ['array'],
            'sustitutos.*.empleado_id' => [
                'required',
                'integer',
                'exists:empleados,id',
            ],
            'sustitutos.*.inicio' => ['required', 'date'],
            'sustitutos.*.fin' => ['required', 'date'],
        ]);


        foreach ($datos['sustitutos'] as $index => $tramo) {
            if ((int) $tramo['empleado_id'] === (int) $datos['empleadoAusenteId']) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "sustitutos.{$index}.empleado_id" =>
                    'El empleado ausente no puede sustituirse a sí mismo.',
                ]);
            }
        }

        DB::transaction(function () use ($datos): void {

            $zonaHoraria = 'Europe/Madrid';

            Empleado::whereKey($datos['empleadoAusenteId'])->lockForUpdate()->firstOrFail();

            $inicio = Carbon::parse($datos['fechaHoraInicio'], $zonaHoraria)->utc();
            $fin = Carbon::parse($datos['fechaHoraFin'], $zonaHoraria)->utc();
            $servicio = app(AbsenceRegistrationService::class);

            if ($this->ausenciaSeleccionadaId) {
                $ausencia = Ausencia::whereIn('estado', [Ausencia::ESTADO_PENDIENTE, Ausencia::ESTADO_APROBADA])
                    ->where('empleado_id', $datos['empleadoAusenteId'])
                    ->lockForUpdate()->findOrFail($this->ausenciaSeleccionadaId);
            } else {
                $coincidentes = $servicio->overlapping($datos['empleadoAusenteId'], $inicio, $fin);
                $ausencia = $coincidentes->first();

                if ($ausencia && ($coincidentes->count() !== 1
                    || ! $ausencia->fecha_hora_inicio->equalTo($inicio)
                    || ! $ausencia->fecha_hora_fin->equalTo($fin)
                    || $ausencia->sustituciones()->exists())) {
                    throw ValidationException::withMessages([
                        'fechaHoraInicio' => 'Ya existe una ausencia para este período. Seleccioná la solicitud existente para gestionar su cobertura.',
                    ]);
                }

                $ausencia ??= $servicio->registrar([
                    'empleado_id' => $datos['empleadoAusenteId'],
                    'tipo' => $datos['tipoAusencia'],
                    'fecha_hora_inicio' => $datos['fechaHoraInicio'],
                    'fecha_hora_fin' => $datos['fechaHoraFin'],
                    'estado' => Ausencia::ESTADO_PENDIENTE,
                    'observaciones' => $datos['observaciones'] ?? null,
                ], 'fechaHoraInicio');
            }

            $sustitucion = Sustitucion::updateOrCreate([
                'ausencia_id' => $ausencia->id,
                'turno_id' => null,
            ], ['modalidad_pago' => $datos['modalidadPago']]);

            $sustitucion->tramos()->delete();

            foreach ($datos['sustitutos'] as $tramo) {
                SustitucionTramo::create([
                    'sustitucion_id' => $sustitucion->id,
                    'empleado_id' => $tramo['empleado_id'],
                    'inicio' => Carbon::parse(
                        $tramo['inicio'],
                        $zonaHoraria
                    )->utc(),
                    'fin' => Carbon::parse(
                        $tramo['fin'],
                        $zonaHoraria
                    )->utc(),
                ]);
            }
        });
        $this->guardadoCorrectamente = true;

        session()->flash(
            'sustitucion_guardada',
            'La cobertura de la ausencia se guardó correctamente.'
        );
    }
    
    public function updatedEmpleadoHistorialFiltro(): void
    {
        $this->resetPage();
    }


    public function render()
    {
        return view('livewire.coordinacion.ausencias-sustituciones', [
            'empleados' => Empleado::where('activo', true)
                ->orderBy('nombre')
                ->orderBy('apellidos')
                ->get(),

            'solicitudesPendientes' => Gate::allows('resolverAusencias')
                ? Ausencia::with('empleado', 'sustituciones.tramos.empleado')
                    ->where('estado', Ausencia::ESTADO_PENDIENTE)
                    ->orderBy('fecha_hora_inicio')->get()
                : collect(),

            'ausenciasDisponibles' => Ausencia::with('empleado', 'sustituciones.tramos')
                ->whereIn('estado', [Ausencia::ESTADO_PENDIENTE, Ausencia::ESTADO_APROBADA])
                ->orderByDesc('fecha_hora_inicio')->get(),

            'historial' => Sustitucion::with([
                'ausencia.empleado',
                'ausencia.aprobador',
                'tramos.empleado',
            ])
                ->when(
                    $this->empleadoHistorialFiltro !== null,
                    fn($query) => $query->whereHas(
                        'ausencia',
                        fn($ausencias) => $ausencias->where(
                            'empleado_id',
                            $this->empleadoHistorialFiltro
                        )
                    )
                )
                ->latest('id')
                ->paginate(10),

        ])->layout('layouts.app', [
            'title' => 'Ausencias y Sustituciones',
        ]);
    }
}
