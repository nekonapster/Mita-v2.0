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

        <button type="button" wire:click="exportarCsv('{{ $semana }}')" wire:loading.attr="disabled"
            wire:target="exportarCsv" class="rounded-lg bg-blue-600 px-4 py-2
           text-sm font-semibold text-white
           hover:bg-blue-500 disabled:opacity-50">
            Exportar CSV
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
                    <th class="p-3">Acciones</th>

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
                        @if ($cierres->has($empleado->id))
                        {{ number_format((float) $computo['jornada_contractual'], 2, ',', '.') }}
                        @else
                        {{ $contrato?->jornada_semanal_horas ?? 'Sin contrato' }}
                        @endif
                    </td>

                    <td class="p-3">
                        {{ number_format(
                        (float) ($cierres->has($empleado->id)
                        ? ($computo['horas_planificadas'] ?? $resumen['horas_planificadas'])
                        : $resumen['horas_planificadas']),
                        2, ',', '.'
                        ) }} h
                    </td>

                    <td class="p-3">
                        {{ number_format(
                        (float) ($cierres->has($empleado->id)
                        ? ($computo['horas_pendientes'] ?? $resumen['horas_pendientes'])
                        : $resumen['horas_pendientes']),
                        2, ',', '.'
                        ) }} h
                    </td>

                    <td class="p-3">
                        {{ number_format($computo['horas_validadas'], 2, ',', '.') }} h
                    </td>

                    <td class="p-3">
                        {{ $computo['diferencia_semanal'] }} h
                        @if (! empty($computo['horas_ausencia_cubiertas_empresa']))
                            <div class="text-xs text-slate-400">
                                Cubiertas por ATAAA {{ number_format($computo['horas_ausencia_cubiertas_empresa'], 2, ',', '.') }} h
                            </div>
                        @endif
                        @if (! empty($computo['horas_descuento_bolsa_sustitucion']))
                            <div class="text-xs text-slate-400">
                                Débito de bolsa {{ number_format($computo['horas_descuento_bolsa_sustitucion'], 2, ',', '.') }} h
                            </div>
                        @endif

                    </td>

                    <td class="p-3 text-amber-400">
                        Pendiente de apertura
                    </td>
                    <td class="p-3 text-amber-400">
                        @if ($cierres->has($empleado->id))
                        <span class="text-emerald-400 font-semibold">
                            Cerrada
                        </span>
                        @else
                        Provisional
                        @endif
                    </td>


                    <td class="p-3">
                        @if ($cierres->has($empleado->id))
                        <span class="text-emerald-400 text-xs">
                            Consolidada
                        </span>
                        @elseif (\Illuminate\Support\Carbon::parse($semana)->endOfWeek()->lt(now()))
                        <button type="button" wire:click="cerrarSemana({{ $empleado->id }}, '{{ $semana }}')"
                            wire:confirm="¿Confirmás el cierre definitivo de la semana {{ $semana }} para {{ $empleado->nombre }} {{ $empleado->apellidos }}? Los valores quedarán consolidados."
                            wire:loading.attr="disabled" wire:target="cerrarSemana"
                            class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-500 disabled:opacity-50">
                            Cerrar semana
                        </button>
                        @else
                        <span class="text-slate-400 text-xs">
                            Semana en curso
                        </span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>