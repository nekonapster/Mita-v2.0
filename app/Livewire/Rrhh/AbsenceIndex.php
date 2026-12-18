<?php

namespace App\Livewire\Rrhh;

use App\Models\Ausencia;
use App\Models\Empleado;
use App\Services\ShiftAssignmentValidator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Livewire\Component;
use Livewire\WithPagination;

class AbsenceIndex extends Component
{
    use WithPagination;

    public string $estadoFiltro = '';
    public string $tipoFiltro = '';
    public ?int $empleadoFiltro = null;

    public bool $modalCrearOpen = false;
    public ?int $empleado_id = null;
    public string $tipo = 'vacaciones';
    public string $fecha_hora_inicio = '';
    public string $fecha_hora_fin = '';
    public string $observaciones = '';

    public function abrirModalCrear(): void
    {
        abort_unless(
            auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh']),
            403,
            'No tienes permisos para registrar ausencias.'
        );

        $this->reset(['empleado_id', 'observaciones']);
        $this->tipo = 'vacaciones';
        $this->fecha_hora_inicio = now()->format('Y-m-d\T09:00');
        $this->fecha_hora_fin = now()->addDays(2)->format('Y-m-d\T18:00');
        $this->empleado_id = Empleado::where('activo', true)->first()?->id;
        $this->modalCrearOpen = true;
    }

    public ?string $feedbackMessage = null;
    public ?string $feedbackError = null;

    public function registrarAusencia(): void
    {
        abort_unless(
            auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh']),
            403,
            'No tienes permisos para registrar ausencias.'
        );
        $this->validate([
            'empleado_id' => 'required|exists:empleados,id',
            'tipo' => 'required|in:vacaciones,baja,permiso,otro',
            'fecha_hora_inicio' => 'required|date',
            'fecha_hora_fin' => 'required|date|after:fecha_hora_inicio',
            'observaciones' => 'nullable|string|max:500',
        ]);

        $ausencia = app(\App\Services\AbsenceRegistrationService::class)->registrar([
            'empleado_id' => $this->empleado_id,
            'tipo' => $this->tipo,
            'fecha_hora_inicio' => $this->fecha_hora_inicio,
            'fecha_hora_fin' => $this->fecha_hora_fin,
            'estado' => Ausencia::ESTADO_APROBADA,
            'observaciones' => $this->observaciones ?: null,
            'aprobado_por' => auth()->id(),
            'aprobado_en' => now(),
        ], 'fecha_hora_inicio');

        $validator = new ShiftAssignmentValidator();
        $conflictos = $validator->marcarConflictosPorAusencia($ausencia);

        $this->modalCrearOpen = false;

        if ($conflictos > 0) {
            $this->feedbackMessage = "Ausencia registrada. Se han detectado {$conflictos} turnos existentes en conflicto que requieren revisión en el cuadrante.";
        } else {
            $this->feedbackMessage = 'Ausencia registrada y aprobada correctamente.';
        }
        $this->feedbackError = null;
    }

    public function aprobar(int $id): void
    {
        $this->feedbackMessage = app(\App\Services\AbsenceRegistrationService::class)->resolver($id, true);
        $this->feedbackError = null;
    }

    public function rechazar(int $id): void
    {
        $this->feedbackMessage = app(\App\Services\AbsenceRegistrationService::class)->resolver($id, false);
        $this->feedbackError = null;
    }

    public function eliminar(int $id): void
    {
        abort_unless(
            auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh']),
            403,
            'No tienes permisos para eliminar ausencias.'
        );
        try {
            $ausencia = Ausencia::findOrFail($id);
            app(\App\Services\AbsenceRegistrationService::class)->eliminar($ausencia);

            $this->feedbackMessage = 'Registro de ausencia eliminado con éxito.';
            $this->feedbackError = null;
        } catch (\Throwable $e) {
            report($e);
            $this->feedbackError = 'No se pudo eliminar la ausencia. Intentá nuevamente.';
            $this->feedbackMessage = null;
        }
    }

    private function consultaAusencias(): Builder
    {
        return Ausencia::with(['empleado.categoria', 'aprobador', 'sustituciones.tramos.empleado'])
            ->when($this->estadoFiltro !== '', fn($q) => $q->where('estado', $this->estadoFiltro))
            ->when($this->tipoFiltro !== '', fn($q) => $q->where('tipo', $this->tipoFiltro))
            ->when($this->empleadoFiltro, fn($q) => $q->where('empleado_id', $this->empleadoFiltro))
            ->orderByRaw("CASE WHEN estado = 'pendiente' THEN 1 ELSE 2 END")
            ->orderBy('fecha_hora_inicio', 'desc');
    }

    private function filasExportacion(): array
    {
        abort_unless(auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh', 'planner']), 403);

        return $this->consultaAusencias()->get()->map(fn (Ausencia $ausencia) => [
            $ausencia->empleado->nombre_completo,
            $ausencia->empleado->categoria?->nombre ?? '—',
            ucfirst($ausencia->tipo),
            $ausencia->fecha_hora_inicio->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i'),
            $ausencia->fecha_hora_fin->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i'),
            $ausencia->observaciones ?: '—',
            $ausencia->tramosSustitucion()->map(fn ($tramo) =>
                $tramo->fechaCobertura() . ' · ' . $tramo->empleado->nombre_completo . ' (' . $tramo->horarioCobertura() . ')'
            )->implode("\n") ?: '—',
            ucfirst($ausencia->estado),
            $ausencia->aprobador?->name ?? '—',
            $ausencia->aprobado_en?->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') ?? '—',
        ])->all();
    }

    private const CABECERAS_EXPORTACION = [
        'Empleado', 'Categoría', 'Tipo', 'Inicio', 'Fin', 'Observaciones / Motivo', 'Sustituciones (fecha, empleado y horario)', 'Estado', 'Resuelto por', 'Fecha de resolución',
    ];

    public function exportarPdf(): StreamedResponse
    {
        $pdf = Pdf::loadView('pdf.ausencias', [
            'cabeceras' => self::CABECERAS_EXPORTACION,
            'filas' => $this->filasExportacion(),
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(
            fn () => print($pdf->output()),
            'ausencias-' . now()->format('Y-m-d') . '.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    public function exportarExcel(): StreamedResponse
    {
        $filas = $this->filasExportacion();
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Ausencias y bajas');
        $hoja->fromArray(self::CABECERAS_EXPORTACION, null, 'A1');

        foreach ($filas as $indice => $fila) {
            foreach ($fila as $columna => $valor) {
                $hoja->setCellValueExplicit([$columna + 1, $indice + 2], $valor, DataType::TYPE_STRING);
            }
        }

        $hoja->getStyle('A1:J1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $hoja->getStyle('A1:J1')->getFill()->setFillType('solid')->getStartColor()->setRGB('334155');
        foreach (['A' => 28, 'B' => 24, 'C' => 16, 'D' => 21, 'E' => 21, 'F' => 50, 'G' => 58, 'H' => 18, 'I' => 24, 'J' => 22] as $columna => $ancho) {
            $hoja->getColumnDimension($columna)->setWidth($ancho);
        }
        $ultimaFila = count($filas) + 1;
        $hoja->getStyle("A1:J{$ultimaFila}")->getAlignment()->setWrapText(true);
        $hoja->setAutoFilter("A1:J{$ultimaFila}");
        $hoja->freezePane('A2');

        return response()->streamDownload(
            function () use ($libro) {
                (new Xlsx($libro))->save('php://output');
                $libro->disconnectWorksheets();
            },
            'ausencias-' . now()->format('Y-m-d') . '.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function render()
    {
        return view('livewire.rrhh.absence-index', [
            'ausencias' => $this->consultaAusencias()->paginate(10),
            'empleados' => Empleado::where('activo', true)->orderBy('nombre')->get(),
        ])->layout('layouts.app', ['title' => 'Gestión de Ausencias y Bajas']);
    }
}
