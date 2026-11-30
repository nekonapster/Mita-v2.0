<div class="p-6 space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-white">
            Cómputo de Jornadas
        </h1>

        <p class="text-sm text-slate-400">
            Semana del {{ $semana }} · Cómputos provisionales
        </p>

        <p class="mt-2 text-slate-400">
            Consulta de jornadas contractuales y bolsa de horas.
        </p>
    </div>

    <form method="GET" action="{{ route('rrhh.jornadas') }}" class="flex flex-wrap items-end gap-3">

        <div>
            <label for="semana" class="block text-sm text-slate-400 mb-1">
                Seleccionar semana
            </label>

            <input type="date" id="semana" name="semana" value="{{ $semana }}" class="rounded-lg border border-slate-600 bg-slate-800
                   px-3 py-2 text-white">
        </div>

        <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2
                   text-sm font-semibold text-white hover:bg-emerald-500">
            Consultar
        </button>
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-700">

        <table class="w-full text-sm text-left">
            <thead class="bg-slate-800 text-slate-300">
                <tr>
                    <th class="p-3">Empleado</th>
                    <th class="p-3">Jornada semanal</th>
                    <th class="p-3">Horas planificadas</th>
                    <th class="p-3">Horas pendientes</th>
                    <th class="p-3">Horas validadas</th>
                    <th class="p-3">Diferencia semanal</th>
                    <th class="p-3">Bolsa acumulada</th>
                    <th class="p-3">Estado</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-slate-700">
                @foreach ($empleados as $empleado)
                @php
                $contrato = $empleado->contratos
                ->sortByDesc('fecha_inicio')
                ->first();

                $computo = $computos[$empleado->id];

                $resumen = (new \App\Services\EmployeeHoursSummaryService())->calcular(
                $empleado,
                \Carbon\Carbon::parse($semana)->startOfWeek()->toDateString(),
                \Carbon\Carbon::parse($semana)->endOfWeek()->toDateString()
                );
                @endphp

                <tr class="text-slate-200">
                    <td class="p-3">
                        {{ $empleado->nombre }} {{ $empleado->apellidos }}
                    </td>

                    <td class="p-3">
                        {{ $contrato?->jornada_semanal_horas ?? 'Sin contrato' }}
                    </td>

                    <td class="p-3">
                        {{ number_format($resumen['horas_planificadas'], 2, ',', '.') }} h
                    </td>

                    <td class="p-3">
                        {{ number_format($resumen['horas_pendientes'], 2, ',', '.') }} h
                    </td>

                    <td class="p-3">
                        {{ number_format($computo['horas_validadas'], 2, ',', '.') }} h
                    </td>

                    <td class="p-3">
                        {{ $computo['diferencia_semanal'] }} h
                    </td>

                    <td class="p-3 text-amber-400">
                        Provisional
                    </td>
                    <td class="p-3 text-amber-400">
                        Pendiente de apertura
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>