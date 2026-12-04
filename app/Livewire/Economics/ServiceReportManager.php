<?php

namespace App\Livewire\Economics;

use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use App\Models\Proyecto;
use App\Models\Actividad;
use App\Services\ServiceReportService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ServiceReportManager extends Component
{
    public ?int $proyectoId = null;
    public ?int $instalacionId = null;
    public ?int $actividadId = null;
    public string $fechaDesde = '';
    public string $fechaHasta = '';
    #[Locked]
    public ?array $informe = null;
    public int $porPagina = 25;
    public string $busqueda = '';

    #[Locked]
    public string $ordenCampo = 'fecha';

    #[Locked]
    public string $ordenDireccion = 'asc';

    #[Locked]
    public int $paginaActual = 1;

    #[Locked]
    public int $totalServicios = 0;

    #[Locked]
    public int $totalPaginas = 1;
    #[Locked]
    public ?string $informeCacheId = null;

    public function boot(): void
    {
        Gate::authorize('consultarInformesSVC');
    }

    public function mount(): void
    {
        $hoy = now('Europe/Madrid');

        $this->fechaDesde = $hoy->copy()
            ->startOfMonth()
            ->toDateString();

        $this->fechaHasta = $hoy->copy()
            ->endOfMonth()
            ->toDateString();
    }

    public function updatedProyectoId(): void
    {
        $this->instalacionId = null;

        $this->invalidarInforme();
    }

    public function updatedInstalacionId(): void
    {
        $this->invalidarInforme();
    }

    public function updatedActividadId(): void
    {
        $this->invalidarInforme();
    }

    public function updatedFechaDesde(): void
    {
        $this->invalidarInforme();
    }

    public function updatedFechaHasta(): void
    {
        $this->invalidarInforme();
    }

    private function invalidarInforme(): void
    {
        $clave = $this->claveCacheInforme();

        if ($clave !== null) {
            Cache::forget($clave);
        }

        $this->informeCacheId = null;
        $this->informe = null;
        $this->busqueda = '';
        $this->ordenCampo = 'fecha';
        $this->ordenDireccion = 'asc';

        $this->paginaActual = 1;
        $this->totalServicios = 0;
        $this->totalPaginas = 1;

        $this->resetValidation();
    }

    private function claveCacheInforme(): ?string
    {
        if ($this->informeCacheId === null) {
            return null;
        }

        return sprintf(
            'svc:informe:%s:%s',
            auth()->id(),
            $this->informeCacheId
        );
    }

    public function exportarPdf(): ?\Symfony\Component\HttpFoundation\StreamedResponse
    {
        Gate::authorize('exportarInformesSVC');

        $informeCompleto = $this->obtenerInformeParaExportar();

        if ($informeCompleto === null) {
            return null;
        }

        $proyecto = Proyecto::query()
            ->with('cliente')
            ->findOrFail($this->proyectoId);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView(
            'pdf.informe-svc',
            [
                'proyecto' => $proyecto,
                'fechaDesde' => $this->fechaDesde,
                'fechaHasta' => $this->fechaHasta,
                'informe' => $informeCompleto,
            ]
        )->setPaper('a4', 'landscape');

        $nombreArchivo = sprintf(
            'informe-svc-%s-%s.pdf',
            $this->fechaDesde,
            $this->fechaHasta
        );

        return response()->streamDownload(
            function () use ($pdf) {
                echo $pdf->output();
            },
            $nombreArchivo,
            ['Content-Type' => 'application/pdf']
        );
    }

    public function exportarExcel(): ?\Symfony\Component\HttpFoundation\StreamedResponse
    {
        Gate::authorize('exportarInformesSVC');

        $informeCompleto = $this->obtenerInformeParaExportar();

        if ($informeCompleto === null) {
            return null;
        }

        $proyecto = Proyecto::query()
            ->with('cliente')
            ->findOrFail($this->proyectoId);

        $libro = app(\App\Services\ServiceReportExcelService::class)
            ->generarLibro(
                $informeCompleto,
                $proyecto->cliente->razon_social,
                $proyecto->nombre,
                $this->fechaDesde,
                $this->fechaHasta
            );

        $nombreArchivo = sprintf(
            'informe-svc-%s-%s.xlsx',
            $this->fechaDesde,
            $this->fechaHasta
        );

        return response()->streamDownload(
            function () use ($libro) {
                $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx(
                    $libro
                );

                $writer->save('php://output');

                $libro->disconnectWorksheets();
            },
            $nombreArchivo,
            [
                'Content-Type' =>
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        );
    }

    private function obtenerInformeParaExportar(): ?array
    {
        if ($this->informe === null || $this->informeCacheId === null) {
            $this->addError(
                'informe',
                'Debes generar el informe antes de exportarlo.'
            );

            return null;
        }

        $clave = $this->claveCacheInforme();

        $informeCompleto = $clave !== null
            ? Cache::get($clave)
            : null;

        if ($informeCompleto === null) {
            $this->invalidarInforme();

            $this->addError(
                'informe',
                'El informe ha caducado. Debes generarlo nuevamente.'
            );

            return null;
        }

        return $informeCompleto;
    }

    public function generarInforme(): void
    {
        Gate::authorize('consultarInformesSVC');

        $this->invalidarInforme();

        $this->validate([
            'proyectoId' => ['required', 'integer', 'exists:proyectos,id'],
            'instalacionId' => ['nullable', 'integer', 'exists:instalaciones,id'],
            'actividadId' => ['nullable', 'integer', 'exists:actividades,id'],
            'fechaDesde' => ['required', 'date_format:Y-m-d'],
            'fechaHasta' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:fechaDesde',
            ],
        ], [
            'proyectoId.required' => 'Debes seleccionar un proyecto.',
            'proyectoId.integer' => 'El proyecto seleccionado no es válido.',
            'proyectoId.exists' => 'El proyecto seleccionado no existe.',
            'instalacionId.integer' => 'La instalación seleccionada no es válida.',
            'instalacionId.exists' => 'La instalación seleccionada no existe.',
            'actividadId.integer' => 'La actividad seleccionada no es válida.',
            'actividadId.exists' => 'La actividad seleccionada no existe.',
            'fechaDesde.required' => 'Debes indicar la fecha inicial.',
            'fechaDesde.date_format' => 'La fecha inicial no es válida.',
            'fechaHasta.required' => 'Debes indicar la fecha final.',
            'fechaHasta.date_format' => 'La fecha final no es válida.',
            'fechaHasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        ]);

        $proyecto = Proyecto::findOrFail($this->proyectoId);

        if ($this->instalacionId !== null) {
            $perteneceAlProyecto = $proyecto->instalaciones()
                ->where('instalaciones.id', $this->instalacionId)
                ->exists();

            if (!$perteneceAlProyecto) {
                $this->addError(
                    'instalacionId',
                    'La instalación seleccionada no pertenece al proyecto.'
                );

                return;
            }
        }

        $this->informeCacheId = (string) Str::uuid();

        $informeCompleto = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                $this->fechaDesde,
                $this->fechaHasta,
                $this->instalacionId,
                $this->actividadId
            );

        Cache::put(
            $this->claveCacheInforme(),
            $informeCompleto,
            now()->addMinutes(5)
        );

        $this->cargarPagina();
    }

    public function render()
    {
        $proyectos = Proyecto::query()
            ->with('cliente')
            ->orderBy('nombre')
            ->get();

        $instalaciones = collect();

        if ($this->proyectoId !== null) {
            $proyecto = Proyecto::find($this->proyectoId);

            if ($proyecto !== null) {
                $instalaciones = $proyecto->instalaciones()
                    ->orderBy('instalaciones.nombre')
                    ->get();
            }
        }

        $actividades = Actividad::query()
            ->orderBy('nombre')
            ->get();

        return view('livewire.economics.service-report-manager', [
            'proyectos' => $proyectos,
            'instalaciones' => $instalaciones,
            'actividades' => $actividades,
        ])->layout('layouts.app', [
            'title' => 'Informes de SVC',
        ]);
    }

    private function normalizarBusqueda(?string $texto): string
    {
        return Str::lower(
            Str::ascii(trim($texto ?? ''))
        );
    }

    private function filtrarDetalle(array $detalle): array
    {
        $busqueda = $this->normalizarBusqueda($this->busqueda);

        if ($busqueda === '') {
            return $detalle;
        }

        return collect($detalle)
            ->filter(function (array $servicio) use ($busqueda) {
                $campos = [
                    $servicio['instalacion'],
                    $servicio['actividad'],
                    $servicio['categoria'],
                ];

                foreach ($servicio['profesionales'] as $profesional) {
                    $campos[] = $profesional['nombre_completo'];
                }

                $texto = $this->normalizarBusqueda(
                    implode(' ', $campos)
                );

                return str_contains($texto, $busqueda);
            })
            ->values()
            ->all();
    }

    public function updatedBusqueda(): void
    {
        Gate::authorize('consultarInformesSVC');

        $this->busqueda = Str::limit($this->busqueda, 150, '');

        $this->paginaActual = 1;

        if ($this->informe !== null) {
            $this->cargarPagina();
        }
    }

    public function ordenarPor(string $campo): void
    {
        Gate::authorize('consultarInformesSVC');

        $camposPermitidos = [
            'fecha',
            'instalacion',
            'actividad',
            'horas_planificadas',
            'horas_realizadas',
            'horas_facturables',
            'importe_facturable',
        ];

        if (!in_array($campo, $camposPermitidos, true)) {
            return;
        }

        if ($this->informe === null) {
            return;
        }

        if ($this->ordenCampo === $campo) {
            $this->ordenDireccion =
                $this->ordenDireccion === 'asc'
                ? 'desc'
                : 'asc';
        } else {
            $this->ordenCampo = $campo;
            $this->ordenDireccion = 'asc';
        }

        $this->paginaActual = 1;

        $this->cargarPagina();
    }

    private function ordenarDetalle(array $detalle): array
    {
        return collect($detalle)
            ->sortBy([
                [$this->ordenCampo, $this->ordenDireccion],
            ])
            ->values()
            ->all();
    }

    private function cargarPagina(): void
    {
        Gate::authorize('consultarInformesSVC');

        if (!in_array($this->porPagina, [25, 50, 100], true)) {
            $this->porPagina = 25;
        }

        $clave = $this->claveCacheInforme();

        $informeCompleto = $clave !== null
            ? Cache::get($clave)
            : null;

        if ($informeCompleto === null) {
            $this->invalidarInforme();

            $this->addError(
                'informe',
                'El informe ha caducado. Debes generarlo nuevamente.'
            );

            return;
        }

        $informeCompleto['detalle'] = $this->filtrarDetalle(
            $informeCompleto['detalle']
        );

        $informeCompleto['detalle'] = $this->ordenarDetalle(
            $informeCompleto['detalle']
        );

        $this->totalServicios = count($informeCompleto['detalle']);

        $this->totalPaginas = max(
            1,
            (int) ceil($this->totalServicios / $this->porPagina)
        );

        $this->paginaActual = max(
            1,
            min($this->paginaActual, $this->totalPaginas)
        );

        $desplazamiento =
            ($this->paginaActual - 1) * $this->porPagina;

        $informeCompleto['detalle'] = array_slice(
            $informeCompleto['detalle'],
            $desplazamiento,
            $this->porPagina
        );

        $this->informe = $informeCompleto;
    }

    public function siguientePagina(): void
    {
        Gate::authorize('consultarInformesSVC');

        if (
            $this->informe === null
            || $this->paginaActual >= $this->totalPaginas
        ) {
            return;
        }

        $this->paginaActual++;

        $this->cargarPagina();
    }

    public function paginaAnterior(): void
    {
        Gate::authorize('consultarInformesSVC');

        if (
            $this->informe === null
            || $this->paginaActual <= 1
        ) {
            return;
        }

        $this->paginaActual--;

        $this->cargarPagina();
    }

    public function updatedPorPagina(): void
    {
        if (!in_array($this->porPagina, [25, 50, 100], true)) {
            $this->porPagina = 25;
        }

        $this->paginaActual = 1;

        if ($this->informe !== null) {
            $this->cargarPagina();
        }
    }
}
