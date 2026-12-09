<?php

namespace App\Livewire\Economics;

use App\Models\Asignacion;
use App\Models\RegistroHora;
use App\Models\Turno;
use App\Services\MitaClockInbox;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Carbon\Carbon;
use Livewire\Component;
use Livewire\WithPagination;

class TimeEntryValidation extends Component
{
    use WithPagination;

    public string $estadoFiltro = 'pendiente_revision'; // pendiente_revision, validado, ''
    public string $fechaDesde = '';
    public string $fechaHasta = '';

    public array $asignacionesRevision = [];

    // Edición rápida
    public bool $modalEditOpen = false;
    public ?int $registroId = null;
    public string $editInicioReal = '';
    public string $editFinReal = '';
    public int $editDescansoMinutos = 0;
    public string $editObservaciones = '';

    public function mount(): void
    {
        $this->fechaDesde = now()->subWeeks(2)->toDateString();
        $this->fechaHasta = now()->toDateString();
    }

    public function importarFichajes(MitaClockInbox $bandeja): void
    {
        abort_unless(auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh']), 403);
        $this->resetErrorBag('importacion');

        try {
            $resultado = $bandeja->traer();
        } catch (ConnectionException | RequestException) {
            $this->addError('importacion', 'No se pudieron consultar todos los fichajes de MiTaClock. Podés volver a intentar.');
            return;
        }

        $this->estadoFiltro = RegistroHora::ESTADO_PENDIENTE;
        $this->resetPage();
        session()->flash('success', "{$resultado['eventos']} fichaje(s) nuevo(s) guardado(s), {$resultado['partes']} jornada(s) vinculada(s).");
    }

    public function vincularFichajes(string $evento, MitaClockInbox $bandeja): void
    {
        abort_unless(auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh']), 403);
        $this->resetErrorBag();
        $this->validate(["asignacionesRevision.{$evento}" => 'required|integer|exists:asignaciones,id']);
        $bandeja->vincular($evento, (int) $this->asignacionesRevision[$evento]);
        unset($this->asignacionesRevision[$evento]);

        $this->estadoFiltro = RegistroHora::ESTADO_PENDIENTE;
        $this->resetPage();
        session()->flash('success', 'Jornada vinculada. El parte quedó pendiente de revisión.');
    }

    public function validar(int $id): void
    {
        abort_unless(
            auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh', 'accountant']),
            403,
            'No tienes permisos para validar horas.'
        );
        $registro = RegistroHora::findOrFail($id);
        // Impedir validar horas de turnos o asignaciones canceladas.
        abort_if(
            $registro->asignacion?->estado === \App\Models\Asignacion::ESTADO_CANCELADO ||
                $registro->asignacion?->turno?->estado === \App\Models\Turno::ESTADO_CANCELADO,
            403,
            'No se pueden validar horas de turnos o asignaciones canceladas.'
        );
        $registro->update([
            'estado' => RegistroHora::ESTADO_VALIDADO,
            'validado_por' => auth()->id(),
            'validado_en' => now(),
        ]);

        session()->flash('success', 'Registro de horas validado correctamente.');
    }

    public function abrirModalEditar(int $id): void
    {
        abort_unless(
            auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh', 'accountant']),
            403,
            'No tienes permisos para editar registros de horas.'
        );

        $registro = RegistroHora::findOrFail($id);

        $registro = RegistroHora::findOrFail($id);
        $this->registroId = $registro->id;
        $this->editInicioReal = Carbon::parse($registro->inicio_real)->format('Y-m-d\TH:i');
        $this->editFinReal = Carbon::parse($registro->fin_real)->format('Y-m-d\TH:i');
        $this->editDescansoMinutos = $registro->descanso_minutos;
        $this->editObservaciones = $registro->observaciones ?? '';
        $this->modalEditOpen = true;
    }

    public function guardarEdicion(): void
    {
        abort_unless(
            auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh', 'accountant']),
            403,
            'No tienes permisos para modificar registros de horas.'
        );

        $this->validate([
            'editInicioReal' => 'required|date',
            'editFinReal' => 'required|date|after_or_equal:editInicioReal',
            'editDescansoMinutos' => 'required|integer|min:0',
            'editObservaciones' => 'nullable|string|max:500',
        ]);

        $horasComputables = RegistroHora::calcularHoras(
            $this->editInicioReal,
            $this->editFinReal,
            $this->editDescansoMinutos
        );

        $registro = RegistroHora::findOrFail($this->registroId);
        // Impedir modificar horas de turnos o asignaciones canceladas.
        abort_if(
            $registro->asignacion?->estado === \App\Models\Asignacion::ESTADO_CANCELADO ||
                $registro->asignacion?->turno?->estado === \App\Models\Turno::ESTADO_CANCELADO,
            403,
            'No se pueden modificar horas de turnos o asignaciones canceladas.'
        );
        $registro->update([
            'inicio_real' => $this->editInicioReal,
            'fin_real' => $this->editFinReal,
            'descanso_minutos' => $this->editDescansoMinutos,
            'horas_computables' => $horasComputables,
            'observaciones' => $this->editObservaciones ?: null,
            'modificado_por' => auth()->id(),
        ]);

        $this->modalEditOpen = false;
        session()->flash('success', 'Horas realizadas corregidas y recalculadas.');
    }

    public function render()
    {
        $query = RegistroHora::with([
            'asignacion.turno.instalacion.cliente',
            'asignacion.turno.actividad',
            'asignacion.empleado',
            'validador',
        ])
            ->when($this->estadoFiltro !== '', fn($q) => $q->where('estado', $this->estadoFiltro))
            ->when($this->estadoFiltro !== RegistroHora::ESTADO_PENDIENTE, function ($query) {
                $query->whereHas('asignacion.turno', function ($q) {
                    if ($this->fechaDesde) {
                        $q->whereDate('fecha', '>=', $this->fechaDesde);
                    }

                    if ($this->fechaHasta) {
                        $q->whereDate('fecha', '<=', $this->fechaHasta);
                    }
                });
            })
            ->orderBy('created_at', 'desc');

        $puedeImportar = auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh']);
        $sesionesMiTaClock = $puedeImportar ? app(MitaClockInbox::class)->sesiones() : collect();
        $asignacionesRevision = $sesionesMiTaClock->isEmpty()
            ? collect()
            : Asignacion::with(['empleado', 'turno.instalacion'])
                ->where('estado', '!=', Asignacion::ESTADO_CANCELADO)
                ->whereHas('empleado', fn ($query) => $query->whereIn('mitaclock_ref', $sesionesMiTaClock->pluck('referencia')->filter()->unique()))
                ->whereHas('turno', fn ($query) => $query->where('estado', Turno::ESTADO_PUBLICADO))
                ->get()->groupBy(fn (Asignacion $asignacion) => $asignacion->empleado->mitaclock_ref);

        return view('livewire.economics.time-entry-validation', [
            'sesionesMiTaClock' => $sesionesMiTaClock,
            'opcionesMiTaClock' => $asignacionesRevision,
            'registros' => $query->paginate(15),
        ])->layout('layouts.app', ['title' => 'Validación de Horas']);
    }
}
