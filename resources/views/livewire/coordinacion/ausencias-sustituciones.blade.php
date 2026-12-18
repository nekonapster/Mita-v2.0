<div class="space-y-6">

    <div>
        <h1 class="text-xl font-black text-white">
            Coordinación Operativa · Ausencias y Sustituciones
        </h1>
        <p class="text-xs text-slate-400 mt-1">
            Registro de ausencias y cobertura por compañeros.
        </p>
    </div>

    @can('resolverAusencias')
    <section class="bg-slate-900 border border-slate-800 rounded-2xl p-5 space-y-3">
        <h2 class="text-base font-bold text-white">Solicitudes pendientes de aprobación</h2>

        @if(session()->has('ausencia_resuelta'))
            <div role="alert" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs text-emerald-400">
                {{ session('ausencia_resuelta') }}
            </div>
        @endif

        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="text-slate-400 border-b border-slate-700">
                    <tr>
                        <th class="p-3">Empleado</th>
                        <th class="p-3">Período</th>
                        <th class="p-3">Motivo</th>
                        <th class="p-3">Sustituye</th>
                        <th class="p-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-700">
                    @forelse($solicitudesPendientes as $solicitud)
                        <tr wire:key="solicitud-pendiente-{{ $solicitud->id }}">
                            <td class="p-3 font-semibold text-white">{{ $solicitud->empleado->nombre_completo }}</td>
                            <td class="p-3 whitespace-nowrap">
                                {{ $solicitud->fecha_hora_inicio->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') }}
                                <span class="block text-slate-400">Hasta {{ $solicitud->fecha_hora_fin->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</span>
                            </td>
                            <td class="p-3">{{ $solicitud->observaciones ?: ucfirst($solicitud->tipo) }}</td>
                            <td class="p-3">{{ $solicitud->sustitutos()->pluck('nombre_completo')->implode(', ') ?: 'Sin sustituto' }}</td>
                            <td class="p-3 text-right whitespace-nowrap space-x-1">
                                <button type="button" wire:click="gestionarCobertura({{ $solicitud->id }})" class="px-2.5 py-1 rounded-lg bg-slate-800 text-cyan-400 font-semibold">Gestionar cobertura</button>
                                <button type="button" wire:click="aprobar({{ $solicitud->id }})" wire:confirm="¿Aprobar esta ausencia con la cobertura actualmente guardada?" wire:loading.attr="disabled"
                                    class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-semibold">Aprobar</button>
                                <button type="button" wire:click="rechazar({{ $solicitud->id }})" wire:confirm="¿Rechazar esta solicitud?" wire:loading.attr="disabled"
                                    class="px-2.5 py-1 rounded-lg bg-slate-800 text-rose-400 font-semibold">Rechazar</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-4 text-center text-slate-400">No hay solicitudes pendientes de aprobación.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endcan

    @can('registrarSustituciones')
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 w-full space-y-5">

        <h2 class="text-base font-bold text-white">
            Registrar ausencia de empleado / gestionar cobertura
        </h2>



        <div>
            <label class="block text-xs text-slate-300 mb-1">Solicitud de ausencia existente</label>
            <select wire:model.live="ausenciaSeleccionadaId"
                class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white text-xs">
                <option value="">Nueva ausencia</option>
                @foreach($ausenciasDisponibles as $ausencia)
                    <option value="{{ $ausencia->id }}">
                        {{ $ausencia->empleado->nombre_completo }} · {{ $ausencia->fecha_hora_inicio->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') }}
                        – {{ $ausencia->fecha_hora_fin->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') }} · {{ ucfirst($ausencia->estado) }} · {{ $ausencia->sustitutos()->isEmpty() ? 'Sin sustituto' : 'Con sustituto' }}
                    </option>
                @endforeach
            </select>
            @if($ausenciaSeleccionadaId)
                <p class="text-xs text-slate-400 mt-2">Estás gestionando la cobertura de una solicitud existente. Se conservarán su motivo y estado de aprobación.</p>
            @endif
        </div>

        <!-- Datos de la ausencia -->
        <div class="space-y-4">

            <!-- Primera fila: 3 columnas -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">

                <div>
                    <label class="block text-xs text-slate-300 mb-1">Empleado ausente *</label>
                    <select wire:model="empleadoAusenteId" @disabled($ausenciaSeleccionadaId)
                        class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white text-xs">
                        <option value="">Seleccionar empleado...</option>
                        @foreach($empleados as $empleado)
                        <option value="{{ $empleado->id }}">{{ $empleado->nombre_completo }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs text-slate-300 mb-1">Tipo de ausencia *</label>
                    <select wire:model="tipoAusencia" @disabled($ausenciaSeleccionadaId)
                        class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white text-xs">
                        <option value="vacaciones">Vacaciones</option>
                        <option value="baja">Baja médica</option>
                        <option value="permiso">Permiso</option>
                        <option value="otro">Otros motivos</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs text-slate-300 mb-1">Modalidad de pago *</label>
                    <select wire:model="modalidadPago"
                        class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white text-xs">
                        <option value="empresa">Paga ATAAA</option>
                        <option value="empresa_descuento_horas">ATAAA paga y descuenta horas al sustituido</option>
                        <option value="monitor_sustituido">Paga el monitor sustituido</option>
                    </select>
                </div>

            </div>

            <!-- Segunda fila: 2 columnas -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                <div>
                    <label class="block text-xs text-slate-300 mb-1">Fecha y hora de inicio *</label>
                    <input type="datetime-local" wire:model.live="fechaHoraInicio" @disabled($ausenciaSeleccionadaId)
                        class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white text-xs">
                </div>

                <div>
                    <label class="block text-xs text-slate-300 mb-1">Fecha y hora de finalización *</label>
                    <input type="datetime-local" wire:model.live="fechaHoraFin" @disabled($ausenciaSeleccionadaId)
                        class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white text-xs">
                </div>

            </div>

            <!-- Tercera fila: ancho completo -->
            <div>
                <label class="block text-xs text-slate-300 mb-1">Motivo / Observaciones</label>
                <textarea wire:model="observaciones" @disabled($ausenciaSeleccionadaId) rows="2"
                    class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white text-xs"
                    placeholder="Anotaciones adicionales..."></textarea>
            </div>

        </div>



        <div class="border-t border-slate-800 pt-5 space-y-4">

            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-white">
                    Cobertura de la ausencia
                </h3>

                <span class="text-xs text-slate-400">
                    {{ count($sustitutos) }} tramo(s)
                </span>
            </div>

            <p class="text-xs text-slate-400">
                Añadí tantos compañeros como necesites.
                Cada uno puede cubrir una franja horaria diferente.
            </p>

            @foreach($sustitutos as $index => $tramo)
            <div wire:key="sustituto-{{ $tramo['id'] }}"
                class="p-4 rounded-xl bg-slate-950 border border-slate-700 space-y-3">

                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-cyan-400">
                        Sustituto {{ $index + 1 }}
                    </span>

                    <button type="button" wire:click="eliminarSustituto({{ $tramo['id'] }})"
                        class="text-xs text-rose-400 hover:text-rose-300">
                        Eliminar
                    </button>
                </div>

                <div>
                    <label class="block text-xs text-slate-300 mb-1">
                        Empleado sustituto
                    </label>


                    <select wire:model="sustitutos.{{ $index }}.empleado_id"
                        class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white text-xs focus:border-cyan-500">

                        <option value="">Seleccionar compañero...</option>

                        @foreach($empleados as $empleado)
                        <option value="{{ $empleado->id }}">
                            {{ $empleado->nombre_completo }}
                            ({{ $empleado->categoria->nombre ?? 'Sin categoría' }})
                        </option>
                        @endforeach

                    </select>

                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs text-slate-300 mb-1">
                            Inicio
                        </label>

                        <input type="datetime-local" wire:model.live="sustitutos.{{ $index }}.inicio"
                            class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white text-xs">
                    </div>

                    <div>
                        <label class="block text-xs text-slate-300 mb-1">
                            Fin
                        </label>

                        <input type="datetime-local" wire:model.live="sustitutos.{{ $index }}.fin"
                            class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white text-xs">
                    </div>
                </div>
            </div>
            @endforeach

            <button type="button" wire:click="agregarSustituto"
                class="w-full py-2.5 rounded-xl border border-dashed border-slate-600 text-slate-300 hover:border-cyan-500 hover:text-cyan-400 text-xs font-semibold transition">
                + Añadir sustituto
            </button>

            @php
            $cobertura = $this->calcularCobertura();
            @endphp

            <div class="flex gap-6 text-sm">
                <span class="text-emerald-400">
                    CUBIERTAS = {{ $cobertura['cubiertas'] }} hr.
                </span>
                <span> - </span>
                <span class="text-amber-400">
                    SIN CUBRIR = {{ $cobertura['sin_cubrir'] }} hr.
                </span>
            </div>


            @if ($errors->any())
            <div class="rounded-xl border border-red-500/40 bg-red-500/10 p-4">
                <p class="text-sm font-semibold text-red-300 mb-2">
                    No se pudo guardar. Revisá los siguientes datos:
                </p>

                <ul class="list-disc list-inside space-y-1 text-xs text-red-200">
                    @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            @endif

            @if (session()->has('sustitucion_guardada'))
            <div role="alert" class="rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-4 text-sm text-emerald-300"
                role="status">
                {{ session('sustitucion_guardada') }}
            </div>
            @endif


            @if(count($sustitutos) === 0)
            <p class="text-xs text-amber-400">
                Sin sustitutos: la ausencia permanecerá sin cobertura.
            </p>
            @endif

            <div class="flex justify-end pt-5 mt-5">
                @if($guardadoCorrectamente)
                    <button type="button" wire:click="nuevaAusencia" class="px-4 py-2 text-xs text-cyan-400 mr-2">Nueva ausencia</button>
                @endif
                <button type="button" wire:click="guardar" wire:loading.attr="disabled" wire:target="guardar"
                    @disabled($guardadoCorrectamente)
                    class="px-6 py-3 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-sm font-semibold disabled:opacity-50 disabled:cursor-not-allowed">

                    <span wire:loading.remove wire:target="guardar">
                        {{ $guardadoCorrectamente
                        ? 'Cobertura guardada'
                        : ($ausenciaSeleccionadaId ? 'Guardar cobertura' : 'Guardar ausencia y sustituciones') }}
                    </span>

                    <span wire:loading wire:target="guardar">
                        Guardando...
                    </span>
                </button>
            </div>



        </div>
    </div>
    @endcan

    <!-- Historial de sustituciones -->
    <section class="rounded-2xl border border-slate-700 bg-slate-800/50 p-5 space-y-4">

        <h2 class="text-base font-bold text-white">
            Historial de sustituciones
        </h2>

        <div class="flex flex-col sm:flex-row sm:items-end gap-3">
            <div class="w-full sm:max-w-sm">
                <label class="block text-xs text-slate-300 mb-1">
                    Filtrar por empleado ausente
                </label>

                <select wire:model.live="empleadoHistorialFiltro"
                    class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white text-sm">
                    <option value="">Todos los empleados</option>

                    @foreach($empleados as $empleado)
                    <option value="{{ $empleado->id }}">
                        {{ $empleado->nombre_completo }}
                    </option>
                    @endforeach
                </select>
            </div>
        </div>


        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="text-xs text-slate-400 border-b border-slate-700">
                    <tr>
                        <th class="py-3 px-2">Empleado ausente</th>
                        <th class="py-3 px-2">Fecha y horario</th>
                        <th class="py-3 px-2">Estado</th>
                        <th class="py-3 px-2">Fecha de sustitución</th>
                        <th class="py-3 px-2">Sustitutos</th>
                        <th class="py-3 px-2">Modalidad de pago</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-700">
                    @forelse($historial as $sustitucion)
                    @php
                        $tramos = $sustitucion->tramos->sortBy('inicio')->values();
                        if ($tramos->isEmpty()) {
                            $tramos = collect([null]);
                        }
                        $totalTramos = $tramos->count();
                    @endphp
                    @foreach($tramos as $tramo)
                    <tr wire:key="{{ $loop->first ? 'historial-'.$sustitucion->id : 'historial-'.$sustitucion->id.'-tramo-'.$tramo->id }}">
                        @if($loop->first)
                        <td rowspan="{{ $totalTramos }}" class="py-3 px-2 text-white">
                            {{ $sustitucion->ausencia->empleado->nombre_completo }}
                        </td>

                        <td rowspan="{{ $totalTramos }}" class="py-3 px-2 text-slate-300 whitespace-nowrap">
                            {{ $sustitucion->ausencia->fecha_hora_inicio->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') }}
                            —
                            {{ $sustitucion->ausencia->fecha_hora_fin->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') }}
                        </td>

                        <td rowspan="{{ $totalTramos }}" class="py-3 px-2 text-slate-300">
                            {{ ucfirst($sustitucion->ausencia->estado) }}
                            @if($sustitucion->ausencia->aprobador)
                                <span class="block text-xs text-slate-400">Por {{ $sustitucion->ausencia->aprobador->name }}</span>
                            @endif
                            @if($sustitucion->ausencia->aprobado_en)
                                <span class="block text-xs text-slate-400">{{ $sustitucion->ausencia->aprobado_en->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</span>
                            @endif
                        </td>
                        @endif

                        @if($tramo)
                            <td class="py-2 px-2 text-slate-300 whitespace-nowrap">
                                {{ $tramo->fechaCobertura() }}
                            </td>
                            <td class="py-2 px-2 text-slate-300">
                                {{ $tramo->empleado->nombre_completo }}
                                <span class="text-xs text-slate-400">({{ $tramo->horarioCobertura() }})</span>
                            </td>
                        @else
                            <td class="py-2 px-2 text-slate-500">—</td>
                            <td class="py-2 px-2 text-slate-500">Sin sustitutos</td>
                        @endif

                        @if($loop->first)
                        <td rowspan="{{ $totalTramos }}" class="py-3 px-2 text-slate-300">
                            @switch($sustitucion->modalidad_pago)
                            @case('empresa')
                            ATAAA
                            @break
                            @case('empresa_descuento_horas')
                            ATAAA descuenta horas
                            @break
                            @case('monitor_sustituido')
                            Monitor sustituido
                            @break
                            @endswitch
                        </td>
                        @endif
                    </tr>
                    @endforeach
                    @empty
                    <tr>
                        <td colspan="6" class="py-6 text-center text-slate-400">
                            Todavía no hay sustituciones registradas.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($historial->hasPages())
        <div class="mt-4 border-t border-slate-700 pt-4">
            {{ $historial->links() }}
        </div>
        @endif
    </section>

</div>