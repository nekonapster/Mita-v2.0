<?php

namespace App\Livewire\Economics;

use App\Models\Actividad;
use App\Models\Proyecto;
use App\Models\TarifaFacturacion;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Locked;

class ServiceRateManager extends Component
{
    use WithPagination;

    public ?int $proyectoFiltro = null;
    public ?int $actividadFiltro = null;
    public bool $modalOpen = false;
    #[Locked]
    public ?int $tarifaId = null;

    public ?int $proyecto_id = null;
    public ?int $actividad_id = null;

    public string $precio_hora = '';

    public string $modalidad = TarifaFacturacion::MODALIDAD_HORAS_REALES;

    public string $fecha_inicio = '';
    public string $fecha_fin = '';
    public string $observaciones = '';

    public function boot(): void
    {
        Gate::authorize('viewAny', TarifaFacturacion::class);
    }

    public function updatedProyectoFiltro(): void
    {
        $this->resetPage();
    }

    public function updatedActividadFiltro(): void
    {
        $this->resetPage();
    }

    public function abrirModalCrear(): void
    {
        Gate::authorize('create', TarifaFacturacion::class);

        $this->resetValidation();

        $this->reset([
            'proyecto_id',
            'actividad_id',
            'precio_hora',
            'modalidad',
            'fecha_inicio',
            'fecha_fin',
            'observaciones',
            'tarifaId',
        ]);

        $this->proyecto_id = $this->proyectoFiltro;
        $this->actividad_id = $this->actividadFiltro;

        $this->fecha_inicio = now('Europe/Madrid')->toDateString();

        $this->modalOpen = true;
    }

    public function abrirModalEditar(int $id): void
    {
        $tarifa = TarifaFacturacion::findOrFail($id);

        Gate::authorize('update', $tarifa);

        $this->resetValidation();

        $this->tarifaId = $tarifa->id;
        $this->proyecto_id = $tarifa->proyecto_id;
        $this->actividad_id = $tarifa->actividad_id;
        $this->precio_hora = (string) $tarifa->precio_hora;
        $this->modalidad = $tarifa->modalidad;

        $this->fecha_inicio = $tarifa->fecha_inicio->toDateString();
        $this->fecha_fin = $tarifa->fecha_fin?->toDateString() ?? '';

        $this->observaciones = $tarifa->observaciones ?? '';

        $this->modalOpen = true;
    }

    public function guardar(): void
    {
        $tarifa = null;

        if ($this->tarifaId !== null) {
            $tarifa = TarifaFacturacion::findOrFail($this->tarifaId);

            Gate::authorize('update', $tarifa);
        } else {
            Gate::authorize('create', TarifaFacturacion::class);
        }

        $datos = $this->validate([
            'proyecto_id' => 'required|integer|exists:proyectos,id',
            'actividad_id' => 'required|integer|exists:actividades,id',
            'precio_hora' => 'required|numeric|min:0|max:99999999.99|decimal:0,2',
            'modalidad' => 'required|in:horas_reales,horas_planificadas',
            'fecha_inicio' => 'required|date_format:Y-m-d',
            'fecha_fin' => 'nullable|date_format:Y-m-d|after_or_equal:fecha_inicio',
            'observaciones' => 'nullable|string|max:500',
        ]);

        $existeSolapamiento = TarifaFacturacion::query()
            ->where('proyecto_id', $datos['proyecto_id'])
            ->where('actividad_id', $datos['actividad_id'])
            ->when(
                $this->tarifaId !== null,
                fn($query) => $query->where('id', '!=', $this->tarifaId)
            )
            ->where(function ($query) use ($datos) {
                $query->whereNull('fecha_fin')
                    ->orWhereDate(
                        'fecha_fin',
                        '>=',
                        $datos['fecha_inicio']
                    );
            })
            ->when(
                ! empty($datos['fecha_fin']),
                fn($query) => $query->whereDate(
                    'fecha_inicio',
                    '<=',
                    $datos['fecha_fin']
                )
            )
            ->exists();

        if ($existeSolapamiento) {
            $this->addError(
                'fecha_inicio',
                'Ya existe una tarifa de facturación para este proyecto '
                    . 'y actividad con un período de vigencia que se solapa.'
            );

            return;
        }

        $atributos = [
            'proyecto_id' => $datos['proyecto_id'],
            'actividad_id' => $datos['actividad_id'],
            'precio_hora' => $datos['precio_hora'],
            'modalidad' => $datos['modalidad'],
            'fecha_inicio' => $datos['fecha_inicio'],
            'fecha_fin' => $datos['fecha_fin'] ?: null,
            'observaciones' => $datos['observaciones'] ?: null,
        ];

        if ($tarifa !== null) {
            $tarifa->update($atributos);

            $mensaje = 'Tarifa de facturación actualizada correctamente.';
        } else {
            TarifaFacturacion::create($atributos);

            $mensaje = 'Tarifa de facturación registrada correctamente.';
        }

        $this->modalOpen = false;
        $this->tarifaId = null;

        $this->resetPage();

        session()->flash('success', $mensaje);
    }

    public function eliminar(int $id): void
    {
        $tarifa = TarifaFacturacion::findOrFail($id);
        Gate::authorize('delete', $tarifa);

        $tarifa->delete();
        $this->resetPage();

        session()->flash('success', 'Tarifa de facturación eliminada correctamente.');
    }

    public function cerrarModal(): void
    {
        $this->modalOpen = false;

        $this->resetValidation();
    }

    public function render()
    {
        $tarifas = TarifaFacturacion::query()
            ->with(['proyecto', 'actividad'])
            ->when(
                $this->proyectoFiltro !== null,
                fn($query) => $query->where(
                    'proyecto_id',
                    $this->proyectoFiltro
                )
            )
            ->when(
                $this->actividadFiltro !== null,
                fn($query) => $query->where(
                    'actividad_id',
                    $this->actividadFiltro
                )
            )
            ->orderByDesc('fecha_inicio')
            ->orderByDesc('id')
            ->paginate(15);



        return view(
            'livewire.economics.service-rate-manager',
            [
                'tarifas' => $tarifas,

                'proyectos' => Proyecto::query()
                    ->orderBy('nombre')
                    ->get(),

                'actividades' => Actividad::query()
                    ->orderBy('nombre')
                    ->get(),
            ]
        )->layout('layouts.app', [
            'title' => 'Tarifas de Facturación',
        ]);
    }
}
