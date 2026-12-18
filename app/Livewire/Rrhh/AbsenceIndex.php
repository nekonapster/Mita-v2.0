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
            'fecha_hora_fin' => 'required|date|after_or_equal:fecha_hora_inicio',
            'observaciones' => 'nullable|string|max:500',
        ]);

        $ausencia = Ausencia::create([
            'empleado_id' => $this->empleado_id,
            'tipo' => $this->tipo,
            'fecha_hora_inicio' => $this->fecha_hora_inicio,
            'fecha_hora_fin' => $this->fecha_hora_fin,
            'estado' => Ausencia::ESTADO_APROBADA,
            'observaciones' => $this->observaciones ?: null,
            'aprobado_por' => auth()->id(),
            'aprobado_en' => now(),
        ]);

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
        abort_unless(
            auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh']),
            403,
            'No tienes permisos para aprobar ausencias.'
        );

        $ausencia = Ausencia::findOrFail($id);
        $ausencia->update([
            'estado' => Ausencia::ESTADO_APROBADA,
            'aprobado_por' => auth()->id(),
            'aprobado_en' => now(),
        ]);

        $validator = new ShiftAssignmentValidator();
        $conflictos = $validator->marcarConflictosPorAusencia($ausencia);

        if ($conflictos > 0) {
            $this->feedbackMessage = "Ausencia aprobada. ¡Atención: Hay {$conflictos} turnos asignados del empleado en conflicto con esta ausencia!";
        } else {
            $this->feedbackMessage = 'Ausencia aprobada.';
        }
        $this->feedbackError = null;
    }

    public function rechazar(int $id): void
    {
        abort_unless(
            auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh']),
            403,
            'No tienes permisos para rechazar ausencias.'
        );

        $ausencia = Ausencia::findOrFail($id);
        $ausencia->update([
            'estado' => Ausencia::ESTADO_RECHAZADA,
            'aprobado_por' => auth()->id(),
            'aprobado_en' => now(),
        ]);

        $this->feedbackMessage = 'Solicitud de ausencia rechazada.';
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
            $empleadoId = $ausencia->empleado_id;
            $inicio = $ausencia->fecha_hora_inicio;
            $fin = $ausencia->fecha_hora_fin;

            $ausencia->delete();
            abort_unless(
                auth()->user()?->hasRole(['superadmin', 'admin', 'rrhh']),
                403,
                'No tienes permisos para rechazar ausencias.'
            );
            // Limpiar posibles conflictos derivados de esta ausencia en turnos asignados
            $asignacionesEnConflicto = \App\Models\Asignacion::where('empleado_id', $empleadoId)
                ->where('tiene_conflicto', true)
                ->where('motivo_conflicto', 'like', '%Ausencia aprobada sobrevenida%')
                ->whereHas('turno', function ($q) use ($inicio, $fin) {
                    $q->where('hora_inicio', '<', $fin)
                        ->where('hora_fin', '>', $inicio);
                })
                ->get();

            foreach ($asignacionesEnConflicto as $asig) {
                $otraAusencia = Ausencia::where('empleado_id', $empleadoId)
                    ->where('estado', Ausencia::ESTADO_APROBADA)
                    ->where('fecha_hora_inicio', '<', $asig->turno->hora_fin)
                    ->where('fecha_hora_fin', '>', $asig->turno->hora_inicio)
                    ->exists();

                if (! $otraAusencia) {
                    $asig->update([
                        'tiene_conflicto' => false,
                        'motivo_conflicto' => null,
                    ]);
                }
            }

            $this->feedbackMessage = 'Registro de ausencia eliminado con éxito.';
            $this->feedbackError = null;
        } catch (\Throwable $e) {
            $this->feedbackError = 'Error al eliminar la ausencia: ' . $e->getMessage();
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
            $ausencia->sustitutos()->pluck('nombre_completo')->implode(', ') ?: '—',
            ucfirst($ausencia->estado),
        ])->all();
    }

    private const CABECERAS_EXPORTACION = [
        'Empleado', 'Categoría', 'Tipo', 'Inicio', 'Fin', 'Observaciones / Motivo', 'Sustituye', 'Estado',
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

        $hoja->getStyle('A1:H1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $hoja->getStyle('A1:H1')->getFill()->setFillType('solid')->getStartColor()->setRGB('334155');
        foreach (['A' => 28, 'B' => 24, 'C' => 16, 'D' => 21, 'E' => 21, 'F' => 50, 'G' => 38, 'H' => 18] as $columna => $ancho) {
            $hoja->getColumnDimension($columna)->setWidth($ancho);
        }
        $ultimaFila = count($filas) + 1;
        $hoja->getStyle("A1:H{$ultimaFila}")->getAlignment()->setWrapText(true);
        $hoja->setAutoFilter("A1:H{$ultimaFila}");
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
