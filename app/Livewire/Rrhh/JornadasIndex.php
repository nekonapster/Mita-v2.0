<?php

namespace App\Livewire\Rrhh;

use App\Models\Empleado;
use Livewire\Component;
use App\Services\JornadaSemanalService;

class JornadasIndex extends Component
{
    public function exportarCsv(string $semana)
    {
        \Illuminate\Support\Facades\Gate::authorize('consultarJornadas');

        try {
            $fecha = \Carbon\Carbon::createFromFormat('!Y-m-d', $semana);

            if (!$fecha || $fecha->format('Y-m-d') !== $semana) {
                abort(422, 'Fecha de semana no válida.');
            }

            $lunes = $fecha->startOfWeek()->toDateString();
        } catch (\Carbon\Exceptions\InvalidFormatException $e) {
            abort(422, 'Fecha de semana no válida.');
        }

        $domingo = \Carbon\Carbon::parse($lunes)
            ->endOfWeek()
            ->toDateString();

        $empleados = Empleado::query()
            ->where('activo', true)
            ->orderBy('apellidos')
            ->orderBy('nombre')
            ->get();

        $jornadas = new JornadaSemanalService();
        $horas = new \App\Services\EmployeeHoursSummaryService();
        $cierres = \Illuminate\Support\Facades\DB::table('cierres_jornadas')
            ->where('semana_inicio', $lunes)
            ->get()
            ->keyBy('empleado_id');

        return response()->streamDownload(function () use (
            $empleados,
            $lunes,
            $domingo,
            $jornadas,
            $horas,
            $cierres
        ) {
            $salida = fopen('php://output', 'w');

            // BOM UTF-8 para Excel.
            fwrite($salida, "\xEF\xBB\xBF");

            fputcsv($salida, [
                'Empleado',
                'Semana',
                'Jornada contractual',
                'Horas planificadas',
                'Horas pendientes',
                'Horas validadas',
                'Diferencia semanal',
                'Bolsa acumulada',
                'Estado',
                ...$this->columnasDetalleDiario(),
            ], ';');

            $numero = static function (float $valor): string {
                return number_format($valor, 2, ',', '');
            };

            foreach ($empleados as $empleado) {

                $computo = $jornadas->calcular($empleado, $lunes);
                $resumen = $horas->calcular($empleado, $lunes, $domingo);

                $cerrada = $cierres->has($empleado->id);

                if ($cerrada) {
                    $datosConsolidados = json_decode(
                        $cierres->get($empleado->id)->datos_consolidados,
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );

                    $computo = $datosConsolidados;
                }


                $nombre = trim(
                    $empleado->nombre . ' ' . $empleado->apellidos
                );

                // Evitar que Excel interprete nombres como fórmulas.
                if (preg_match('/^[\s]*[=+\-@]/u', $nombre)) {
                    $nombre = "'" . $nombre;
                }

                $detalle = $cerrada
                    ? ($computo['detalle_diario'] ?? null)
                    : $jornadas->detalleDiario($empleado, $lunes);
                $columnasDiarias = array_fill(0, 35, '');
                if ($detalle !== null) {
                    $columnasDiarias = [];
                    foreach ($detalle as $dia) {
                        foreach ($dia as $valor) {
                            $columnasDiarias[] = $numero($valor);
                        }
                    }
                }

                fputcsv($salida, [
                    $nombre,
                    $lunes,
                    $numero((float) $computo['jornada_contractual']),
                    $numero((float) (
                        $cerrada
                        ? $computo['horas_planificadas']
                        : $resumen['horas_planificadas']
                    )),
                    $numero((float) (
                        $cerrada
                        ? $computo['horas_pendientes']
                        : $resumen['horas_pendientes']
                    )),
                    $numero((float) $computo['horas_validadas']),
                    $numero((float) $computo['diferencia_semanal']),
                    'Pendiente de apertura',
                    $cerrada ? 'Cerrada' : 'Provisional',
                    ...$columnasDiarias,
                    $numero((float) ($cerrada ? $computo['horas_planificadas'] : $resumen['horas_planificadas'])
                        - (float) $computo['jornada_contractual']),
                    $detalle === null ? '' : $numero(array_sum(array_column($detalle, 'horas_retribuidas'))),
                    $detalle === null ? '' : $numero(-array_sum(array_column($detalle, 'descuento_bolsa'))),
                ], ';');
            }

            fclose($salida);
        }, "jornadas-{$lunes}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function columnasDetalleDiario(): array
    {
        $columnas = [];
        foreach (['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'] as $dia) {
            foreach (['planificadas', 'validadas', 'pendientes', 'ausencia retribuida sin descuento', 'descuento de bolsa'] as $concepto) {
                $columnas[] = "$dia $concepto";
            }
        }

        return [...$columnas, 'Planificación menos contrato', 'Total ausencia retribuida sin descuento', 'Movimiento de bolsa por incidencias'];
    }

    public function cerrarSemana(int $empleadoId, string $semana): void
    {
        // Autorización independiente de la visibilidad del botón.
        \Illuminate\Support\Facades\Gate::authorize('consultarJornadas');

        $usuario = auth()->user();

        if (!$usuario || (
            !$usuario->isSuperAdmin()
            && !$usuario->hasRole([
                \App\Models\Role::ADMIN,
                \App\Models\Role::RRHH,
            ])
        )) {
            abort(403);
        }

        $empleado = Empleado::findOrFail($empleadoId);

        app(\App\Services\JornadaClosingService::class)
            ->cerrarSemana($empleado, $semana, $usuario);

        $this->semanaSeleccionada = \Carbon\Carbon::parse($semana)
            ->startOfWeek()
            ->toDateString();

        session()->flash(
            'success',
            'La jornada semanal se ha cerrado correctamente.'
        );
    }

    public string $semanaSeleccionada = '';

    public function mount(): void
    {
        $semana = request()->query('semana', now()->startOfWeek()->toDateString());

        if (!is_string($semana) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana)) {
            $semana = now()->startOfWeek()->toDateString();
        }

        try {
            $this->semanaSeleccionada = \Carbon\Carbon::createFromFormat('!Y-m-d', $semana)
                ->startOfWeek()
                ->toDateString();
        } catch (\Throwable $e) {
            $this->semanaSeleccionada = now()->startOfWeek()->toDateString();
        }
    }

    public function render()
    {
        $empleados = Empleado::query()
            ->with('contratos')
            ->where('activo', true)
            ->orderBy('apellidos')
            ->orderBy('nombre')
            ->get();


        // $semana = request()->query('semana', now()->startOfWeek()->toDateString());
        $semana = $this->semanaSeleccionada;

        if (!is_string($semana) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana)) {
            $semana = now()->startOfWeek()->toDateString();
        }

        try {
            $semana = \Carbon\Carbon::createFromFormat('!Y-m-d', $semana)
                ->startOfWeek()
                ->toDateString();
        } catch (\Throwable $e) {
            $semana = now()->startOfWeek()->toDateString();
        }

        $servicio = new JornadaSemanalService();
        $computos = [];

        foreach ($empleados as $empleado) {
            $computos[$empleado->id] = $servicio->calcular($empleado, $semana);
        }

        $cierres = \Illuminate\Support\Facades\DB::table('cierres_jornadas')
            ->where('semana_inicio', $semana)
            ->get()
            ->keyBy('empleado_id');

        foreach ($cierres as $empleadoId => $cierre) {
            $datos = json_decode($cierre->datos_consolidados, true);

            if (isset($computos[$empleadoId]) && is_array($datos)) {
                $computos[$empleadoId] = $datos;
            }
        }

        return view('livewire.rrhh.jornadas-index', [
            'empleados' => $empleados,
            'semana' => $semana,
            'computos' => $computos,
            'cierres' => $cierres,
        ])->layout('layouts.app', [
            'title' => 'Cómputo de Jornadas',
        ]);
    }
}
