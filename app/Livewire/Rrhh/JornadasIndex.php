<?php

namespace App\Livewire\Rrhh;

use App\Models\Empleado;
use Livewire\Component;
use App\Services\JornadaSemanalService;

class JornadasIndex extends Component
{
    public function render()
    {
        $empleados = Empleado::query()
            ->with('contratos')
            ->where('activo', true)
            ->orderBy('apellidos')
            ->orderBy('nombre')
            ->get();


        $semana = request()->query('semana', now()->startOfWeek()->toDateString());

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

        return view('livewire.rrhh.jornadas-index', [
            'empleados' => $empleados,
            'semana' => $semana,
            'computos' => $computos,
        ])->layout('layouts.app', [
            'title' => 'Cómputo de Jornadas',
        ]);
    }
}
