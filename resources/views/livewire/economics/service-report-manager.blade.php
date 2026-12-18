<div class="space-y-6">

    {{-- Cabecera --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-black text-white flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-indigo-400"></span>
                Informes de SVC
            </h1>

            <p class="text-xs text-slate-400 mt-1">
                Consulta y certificación de los servicios prestados
                por proyecto, instalación, actividad y período.
            </p>
        </div>
    </div>

    {{-- Filtros de consulta --}}
    <div id="svc-filtros-compactos" class="bg-slate-900/80 p-3 rounded-xl border border-slate-800">



        <div class="gap-3 items-start"
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));">

            {{-- Proyecto --}}
            <div style="min-width: 0;">
                <label for="svc-proyecto" class="block text-[10px] text-slate-400 mb-1 font-semibold uppercase">
                    Proyecto *
                </label>

                <select id="svc-proyecto" wire:model.live.number="proyectoId"
                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-xs text-white focus:border-cyan-500">

                    <option value="">Seleccionar proyecto</option>

                    @foreach ($proyectos as $proyecto)
                    <option value="{{ $proyecto->id }}">
                        {{ $proyecto->nombre }} — {{ $proyecto->cliente->razon_social }}
                    </option>
                    @endforeach

                </select>

                @error('proyectoId')
                <span class="block mt-1 text-rose-400 text-[10px]">
                    {{ $message }}
                </span>
                @enderror
            </div>

            {{-- Instalación --}}
            <div style="min-width: 0;">
                <label for="svc-instalacion" class="block text-[10px] text-slate-400 mb-1 font-semibold uppercase">
                    Instalación
                </label>

                <select id="svc-instalacion" wire:key="svc-instalaciones-{{ $proyectoId ?? 'sin-proyecto' }}"
                    wire:model.live.number="instalacionId" @disabled($proyectoId===null)
                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-xs text-white focus:border-cyan-500 disabled:opacity-50">

                    <option value="">Todas las instalaciones</option>

                    @foreach ($instalaciones as $instalacion)
                    <option value="{{ $instalacion->id }}">
                        {{ $instalacion->nombre }}
                    </option>
                    @endforeach

                </select>

                @error('instalacionId')
                <span class="block mt-1 text-rose-400 text-[10px]">
                    {{ $message }}
                </span>
                @enderror
            </div>

            {{-- Actividad --}}
            <div style="min-width: 0;">
                <label for="svc-actividad" class="block text-[10px] text-slate-400 mb-1 font-semibold uppercase">
                    Actividad
                </label>

                <select id="svc-actividad" wire:model.live.number="actividadId"
                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-xs text-white focus:border-cyan-500">

                    <option value="">Todas las actividades</option>

                    @foreach ($actividades as $actividad)
                    <option value="{{ $actividad->id }}">
                        {{ $actividad->nombre }}
                        {{ !$actividad->activo ? '(Histórica)' : '' }}
                    </option>
                    @endforeach

                </select>

                @error('actividadId')
                <span class="block mt-1 text-rose-400 text-[10px]">
                    {{ $message }}
                </span>
                @enderror
            </div>

            {{-- Fecha inicial --}}
            <div style="min-width: 0;">
                <label for="svc-desde" class="block text-[10px] text-slate-400 mb-1 font-semibold uppercase">
                    Desde *
                </label>

                <input id="svc-desde" type="date" wire:model.live="fechaDesde"
                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-xs text-white focus:border-cyan-500">

                @error('fechaDesde')
                <span class="block mt-1 text-rose-400 text-[10px]">
                    {{ $message }}
                </span>
                @enderror
            </div>

            {{-- Fecha final --}}
            <div style="min-width: 0;">
                <label for="svc-hasta" class="block text-[10px] text-slate-400 mb-1 font-semibold uppercase">
                    Hasta *
                </label>

                <input id="svc-hasta" type="date" wire:model.live="fechaHasta"
                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-xs text-white focus:border-cyan-500">

                @error('fechaHasta')
                <span class="block mt-1 text-rose-400 text-[10px]">
                    {{ $message }}
                </span>
                @enderror
            </div>

        </div>

        {{-- Acción de generación --}}
        <div class="flex items-center justify-between gap-3 mt-3">

            <p class="text-[10px] text-slate-500">
                * Campos obligatorios.
            </p>

            <button type="button" wire:click="generarInforme" wire:loading.attr="disabled" wire:target="generarInforme"
                @disabled($proyectoId===null)
                class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-indigo-600 hover:bg-indigo-500 text-white transition disabled:opacity-50 disabled:cursor-not-allowed">

                <span wire:loading.remove wire:target="generarInforme">
                    Generar informe
                </span>

                <span wire:loading wire:target="generarInforme">
                    Generando...
                </span>

            </button>

        </div>

    </div>

    {{-- Aviso de caducidad del informe --}}
    @error('informe')

    <div id="svc-error-informe" role="alert"
        class="flex items-start gap-3 bg-amber-500/10 border border-amber-500/30 rounded-xl px-4 py-3">

        <svg class="w-5 h-5 shrink-0 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">

            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />

        </svg>

        <div>
            <p class="text-xs font-bold text-amber-400">
                Informe caducado
            </p>

            <p class="text-xs text-amber-300 mt-1">
                {{ $message }}
            </p>
        </div>

    </div>

    @enderror

    {{-- Resultados del informe --}}
    @if ($informe !== null)

    {{-- Acciones de exportación --}}
    @can('exportarInformesSVC')

    <div class="flex flex-wrap items-center justify-end gap-2">

        <button id="svc-exportar-pdf" type="button" wire:click="exportarPdf" wire:loading.attr="disabled"
            wire:target="exportarPdf" class="px-4 py-2 rounded-xl text-xs font-semibold
                       bg-rose-500/10 border border-rose-500/30
                       text-rose-400 hover:bg-rose-500/20
                       transition flex items-center gap-2
                       disabled:opacity-50 disabled:cursor-not-allowed">

            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v7m0 0l-3-3m3 3l3-3M7 21h10a2 2 0
                           002-2V9l-6-6H7a2 2 0 00-2 2v14a2 2 0 002 2z">
                </path>

            </svg>

            <span wire:loading.remove wire:target="exportarPdf">
                Exportar PDF
            </span>

            <span wire:loading wire:target="exportarPdf">
                Generando PDF...
            </span>

        </button>

        <button id="svc-exportar-excel" type="button" wire:click="exportarExcel" wire:loading.attr="disabled"
            wire:target="exportarExcel" class="px-4 py-2 rounded-xl text-xs font-semibold
                       bg-emerald-500/10 border border-emerald-500/30
                       text-emerald-400 hover:bg-emerald-500/20
                       transition flex items-center gap-2
                       disabled:opacity-50 disabled:cursor-not-allowed">

            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-6m3 6v-8m3 8v-4M7 21h10a2 2 0
                           002-2V9l-6-6H7a2 2 0 00-2 2v14a2 2 0 002 2z">
                </path>

            </svg>

            <span wire:loading.remove wire:target="exportarExcel">
                Exportar Excel
            </span>

            <span wire:loading wire:target="exportarExcel">
                Generando Excel...
            </span>

        </button>

    </div>

    @endcan

    {{-- Advertencia de facturación --}}
    @if ($informe['facturacion_incompleta'])

    <div role="alert" data-alert-key="{{ $informeCacheId }}" wire:key="facturacion-incompleta-{{ $informeCacheId }}" class="bg-amber-500/10 border border-amber-500/30 rounded-2xl p-4 flex items-start gap-3">

        <svg class="w-6 h-6 text-amber-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">

            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z">
            </path>

        </svg>

        <div class="space-y-1">

            <h3 class="text-sm font-bold text-amber-400">
                Facturación incompleta
            </h3>

            <p class="text-xs font-semibold text-slate-200">
                El importe facturable es provisional.
            </p>

            <p class="text-xs text-slate-400">
                Revisa las tarifas contractuales, la cobertura de los
                servicios y los registros horarios pendientes antes
                de certificar los servicios prestados.
            </p>

        </div>

    </div>

    @endif

    <div class="space-y-4">

        <h2 class="text-sm font-bold text-white flex items-center gap-2">
            <span class="w-2 h-2 rounded-full bg-indigo-400"></span>
            Resumen de servicios prestados
        </h2>

        @php
        $indicadores = [
        [
        'titulo' => 'Turnos planificados',
        'valor' => $informe['turnos_planificados'],
        ],
        [
        'titulo' => 'Turnos prestados',
        'valor' => $informe['turnos_prestados'],
        ],
        [
        'titulo' => 'Plazas requeridas',
        'valor' => $informe['plazas_requeridas'],
        ],
        [
        'titulo' => 'Profesionales',
        'valor' => $informe['profesionales'],
        ],
        [
        'titulo' => 'Horas planificadas',
        'valor' => number_format(
        $informe['horas_planificadas'], 2, ',', '.'
        ) . ' h',
        ],
        [
        'titulo' => 'Horas realizadas',
        'valor' => number_format(
        $informe['horas_realizadas'], 2, ',', '.'
        ) . ' h',
        ],
        [
        'titulo' => 'Horas facturables',
        'valor' => number_format(
        $informe['horas_facturables'], 2, ',', '.'
        ) . ' h',
        ],
        [
        'titulo' => 'Importe facturable',
        'valor' => number_format(
        $informe['importe_facturable'], 2, ',', '.'
        ) . ' €',
        ],
        ];
        @endphp

        <div id="svc-indicadores-compactos"
            class="grid grid-cols-2 sm:grid-cols-4 2xl:grid-cols-8 bg-slate-900/80 border border-slate-800 rounded-xl overflow-hidden">

            @foreach ($indicadores as $indicador)

            <div class="px-3 py-2 border-b border-r border-slate-800">

                <p class="text-[10px] uppercase tracking-wide text-slate-400 font-semibold">
                    {{ $indicador['titulo'] }}
                </p>

                <p @class([ 'mt-1 text-lg font-bold tabular-nums' , 'text-amber-400'=>
                    $indicador['titulo'] === 'Importe facturable'
                    && $informe['facturacion_incompleta'],
                    'text-emerald-400' =>
                    $indicador['titulo'] === 'Importe facturable'
                    && !$informe['facturacion_incompleta'],
                    'text-white' =>
                    $indicador['titulo'] !== 'Importe facturable',
                    ])>
                    {{ $indicador['valor'] }}
                </p>

            </div>

            @endforeach

        </div>

    </div>

    {{-- Resumen agrupado por instalación y actividad --}}
    <div class="space-y-3">

        <h2 class="text-sm font-bold text-white flex items-center gap-2">
            <span class="w-2 h-2 rounded-full bg-indigo-400"></span>
            Resumen por instalación y actividad
        </h2>

        <div class="bg-slate-900/80 rounded-2xl border border-slate-800 overflow-hidden">

            <div class="overflow-x-auto">

                <table id="svc-tabla-resumen" class="w-full text-left text-xs whitespace-nowrap">

                    <thead
                        class="bg-slate-950/70 border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-400">

                        <tr>
                            <th class="px-3 py-3">Instalación</th>
                            <th class="px-3 py-3">Actividad</th>
                            <th class="px-3 py-3 text-center">Turnos</th>
                            <th class="px-3 py-3 text-center">Plazas</th>
                            <th class="px-3 py-3 text-right">Planificadas</th>
                            <th class="px-3 py-3 text-right">Realizadas</th>
                            <th class="px-3 py-3 text-right">Facturables</th>
                            <th class="px-3 py-3 text-right">Importe</th>
                            <th class="px-3 py-3">Estado</th>
                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-800">

                        @forelse ($informe['resumen'] as $grupo)

                        <tr class="hover:bg-slate-800/40 transition">

                            <td class="px-2 py-2.5 font-semibold text-white">
                                {{ $grupo['instalacion'] }}
                            </td>

                            <td class="px-2 py-2.5 text-slate-300 whitespace-normal">
                                {{ $grupo['actividad'] }}
                            </td>

                            <td class="px-2 py-2.5 text-center text-slate-300">
                                {{ $grupo['turnos_planificados'] }}
                            </td>

                            <td class="px-2 py-2.5 text-center text-slate-300">
                                {{ $grupo['plazas_requeridas'] }}
                            </td>

                            <td class="px-2 py-2.5 text-right text-slate-300 tabular-nums">
                                {{ number_format($grupo['horas_planificadas'], 2, ',', '.') }} h
                            </td>

                            <td class="px-2 py-2.5 text-right text-slate-300 tabular-nums">
                                {{ number_format($grupo['horas_realizadas'], 2, ',', '.') }} h
                            </td>

                            <td class="px-2 py-2.5 text-right font-semibold text-white tabular-nums">
                                {{ number_format($grupo['horas_facturables'], 2, ',', '.') }} h
                            </td>

                            <td @class([ 'px-2 py-2.5 text-right font-bold tabular-nums' , 'text-amber-400'=>
                                $grupo['facturacion_incompleta'],
                                'text-emerald-400' => !$grupo['facturacion_incompleta'],
                                ])>
                                {{ number_format($grupo['importe_facturable'], 2, ',', '.') }} €
                            </td>

                            <td class="px-2 py-2.5">

                                @if ($grupo['facturacion_incompleta'])

                                <span
                                    class="inline-flex px-2 py-1 rounded-md bg-amber-500/10 text-amber-400 text-[10px]">
                                    Incompleto
                                </span>

                                @else

                                <span
                                    class="inline-flex px-2 py-1 rounded-md bg-emerald-500/10 text-emerald-400 text-[10px]">
                                    Completo
                                </span>

                                @endif

                            </td>

                        </tr>

                        @empty

                        <tr>
                            <td colspan="9" class="px-4 py-6 text-center text-slate-400">
                                No hay servicios para resumir.
                            </td>
                        </tr>

                        @endforelse

                    </tbody>

                    <tfoot class="bg-slate-950/70 border-t border-slate-700 font-bold text-white">

                        <tr>

                            <td colspan="2" class="px-3 py-3">
                                TOTAL
                            </td>

                            <td class="px-3 py-3 text-center">
                                {{ $informe['turnos_planificados'] }}
                            </td>

                            <td class="px-3 py-3 text-center">
                                {{ $informe['plazas_requeridas'] }}
                            </td>

                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ number_format($informe['horas_planificadas'], 2, ',', '.') }} h
                            </td>

                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ number_format($informe['horas_realizadas'], 2, ',', '.') }} h
                            </td>

                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ number_format($informe['horas_facturables'], 2, ',', '.') }} h
                            </td>

                            <td @class([ 'px-3 py-3 text-right tabular-nums' , 'text-amber-400'=>
                                $informe['facturacion_incompleta'],
                                'text-emerald-400' => !$informe['facturacion_incompleta'],
                                ])>
                                {{ number_format($informe['importe_facturable'], 2, ',', '.') }} €
                            </td>

                            <td></td>

                        </tr>

                    </tfoot>

                </table>

            </div>

        </div>

    </div>

    {{-- Detalle de servicios prestados --}}
    <div class="space-y-3">

        <div class="flex items-center justify-between gap-3" style="flex-wrap: wrap;">

            <h2 class="text-sm font-bold text-white flex items-center gap-2">
                <span class="w-2 h-2 rounded-full bg-indigo-400"></span>
                Detalle de servicios prestados
            </h2>

            <div class="flex items-center gap-3" style="flex-wrap: wrap; margin-left: auto;">

                {{-- Contador de coincidencias --}}
                <span class="text-xs text-slate-400 whitespace-nowrap tabular-nums">
                    {{ $totalServicios }} de {{ $informe['turnos_planificados'] }} servicios
                </span>

                {{-- Buscador de servicios --}}
                <div class="flex items-center gap-2 bg-slate-950 border border-slate-700 rounded-lg px-3 py-1.5"
                    style="width: 350px; max-width: 100%;">

                    <svg class="text-slate-400 shrink-0" style="width: 16px; height: 16px;" fill="none"
                        stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">

                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />

                    </svg>

                    <input id="svc-buscador" type="search" wire:model.live.debounce.300ms="busqueda" maxlength="150"
                        autocomplete="off" aria-label="Buscar servicios"
                        placeholder="Buscar profesional, instalación, actividad o categoría" class="text-xs text-white"
                        style="flex: 1; min-width: 0; width: 100%; background: transparent; border: 0; outline: none; padding: 4px 0;">

                </div>

            </div>

        </div>

        @if (trim($busqueda) !== '')

        <p class="text-[10px] text-slate-500">
            La búsqueda filtra únicamente el detalle.
            Los totales globales del informe permanecen intactos.
        </p>

        @endif

        <div class="bg-slate-900/80 rounded-2xl border border-slate-800 overflow-hidden">

            <div class="overflow-x-auto">

                <table id="svc-tabla-detalle" class="w-full text-left text-xs" style="width: 100%; table-layout: auto;">

                    <thead
                        class="bg-slate-950/70 border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-400">

                        @php
                        $columnasDetalle = [
                        ['campo' => 'fecha', 'titulo' => 'Fecha', 'alineacion' => 'left'],
                        ['campo' => 'instalacion', 'titulo' => 'Instalación', 'alineacion' => 'left'],
                        ['campo' => 'actividad', 'titulo' => 'Actividad', 'alineacion' => 'left'],
                        ['campo' => null, 'titulo' => 'Profesionales', 'alineacion' => 'left'],
                        ['campo' => null, 'titulo' => 'Plazas', 'alineacion' => 'center'],
                        ['campo' => 'horas_planificadas', 'titulo' => 'Planif.', 'alineacion' => 'right'],
                        ['campo' => 'horas_realizadas', 'titulo' => 'Realizadas', 'alineacion' => 'right'],
                        ['campo' => 'horas_facturables', 'titulo' => 'Facturables', 'alineacion' => 'right'],
                        ['campo' => null, 'titulo' => 'Tarifa', 'alineacion' => 'right'],
                        ['campo' => null, 'titulo' => 'Modalidad de facturación', 'alineacion' => 'left'],
                        ['campo' => 'importe_facturable', 'titulo' => 'Importe', 'alineacion' => 'right'],
                        ['campo' => null, 'titulo' => 'Estado', 'alineacion' => 'left'],
                        ];
                        @endphp

                        <tr>

                            {{-- Columna de expansión --}}
                            <th scope="col" aria-label="Detalle del turno"
                                style="width: 28px; min-width: 28px; padding: 0;">
                            </th>

                            @foreach ($columnasDetalle as $columna)

                            <th scope="col" @class([ 'px-2 py-2.5' , 'text-left'=>
                                $columna['alineacion'] === 'left',
                                'text-right' => $columna['alineacion'] === 'right',
                                'text-center' => $columna['alineacion'] === 'center',
                                ])
                                @if ($columna['campo'] !== null && $ordenCampo === $columna['campo'])
                                aria-sort="{{ $ordenDireccion === 'asc' ? 'ascending' : 'descending' }}"
                                @endif
                                >

                                @if ($columna['campo'] !== null)

                                <button type="button" id="svc-orden-{{ $columna['campo'] }}"
                                    wire:click="ordenarPor('{{ $columna['campo'] }}')" wire:loading.attr="disabled"
                                    wire:target="ordenarPor" title="Ordenar por {{ $columna['titulo'] }}"
                                    @class([ 'inline-flex items-center gap-1 uppercase tracking-wider transition hover:text-white'
                                    , 'text-indigo-300'=> $ordenCampo === $columna['campo'],
                                    'text-slate-400' => $ordenCampo !== $columna['campo'],
                                    ])>

                                    {{ $columna['titulo'] }}

                                    <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                                        @if ($ordenCampo === $columna['campo'])

                                        @if ($ordenDireccion === 'asc')

                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 19V5m-6 6 6-6 6 6" />

                                        @else

                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 5v14m-6-6 6 6 6-6" />

                                        @endif

                                        @else

                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                            d="M8 16V4m-4 4 4-4 4 4M16 8v12m-4-4 4 4 4-4" />

                                        @endif

                                    </svg>

                                </button>

                                @else

                                {{ $columna['titulo'] }}

                                @endif

                            </th>

                            @endforeach

                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-800" x-data="{ turnoExpandido: null }">

                        @forelse ($informe['detalle'] as $servicio)

                        <tr wire:key="svc-detalle-{{ $servicio['turno_id'] }}"
                            class="hover:bg-slate-800/40 transition align-top">

                            {{-- Expandir detalle --}}
                            <td class="px-2 py-2.5 text-center">

                                <button type="button" title="Ver detalle del turno" aria-label="Ver detalle del turno"
                                    aria-expanded="false"
                                    x-bind:aria-expanded="turnoExpandido === {{ $servicio['turno_id'] }}"
                                    x-on:click="turnoExpandido = turnoExpandido === {{ $servicio['turno_id'] }} ? null : {{ $servicio['turno_id'] }}"
                                    class="p-1 rounded-md text-slate-400 hover:text-white hover:bg-slate-700 transition">

                                    <svg class="w-4 h-4 transition-transform"
                                        x-bind:class="{ 'rotate-90': turnoExpandido === {{ $servicio['turno_id'] }} }"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">

                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 18l6-6-6-6" />

                                    </svg>

                                </button>

                            </td>

                            {{-- Fecha --}}
                            <td class="px-2 py-2.5 text-slate-300">
                                {{ \Carbon\Carbon::parse($servicio['fecha'])->format('d/m/Y') }}
                            </td>

                            {{-- Instalación --}}
                            <td class="px-2 py-2.5 font-semibold text-white">
                                {{ $servicio['instalacion'] }}
                            </td>

                            {{-- Actividad y categoría --}}
                            <td class="px-2 py-2.5 whitespace-normal"
                                style="max-width: 220px; overflow-wrap: anywhere;">

                                <p class="text-slate-200">
                                    {{ $servicio['actividad'] }}
                                </p>

                                <p class="text-[10px] text-slate-500 mt-0.5">
                                    {{ $servicio['categoria'] }}
                                </p>

                            </td>

                            {{-- Profesionales --}}
                            <td class="px-2 py-2.5">

                                @forelse ($servicio['profesionales'] as $profesional)

                                <div class="mb-1 last:mb-0">

                                    <p class="text-slate-200 font-medium">
                                        {{ $profesional['nombre_completo'] }}
                                    </p>

                                    @if ($profesional['inicio_real'] && $profesional['fin_real'])

                                    <p class="text-[10px] text-slate-400">

                                        {{ \Carbon\Carbon::parse($profesional['inicio_real'])->format('H:i') }}
                                        –
                                        {{ \Carbon\Carbon::parse($profesional['fin_real'])->format('H:i') }}

                                        @if ($profesional['descanso_minutos'] !== null)
                                        · {{ $profesional['descanso_minutos'] }} min descanso
                                        @endif

                                    </p>

                                    @else

                                    <p class="text-[10px] text-slate-500">
                                        Sin horario validado
                                    </p>

                                    @endif

                                </div>

                                @empty

                                <span class="text-amber-400 text-[10px]">
                                    No hay profesionales asignados.
                                </span>

                                @endforelse

                            </td>

                            {{-- Plazas --}}
                            <td class="px-2 py-2.5 text-center text-slate-300">
                                {{ $servicio['plazas_requeridas'] }}
                            </td>

                            {{-- Horas planificadas --}}
                            <td class="px-2 py-2.5 text-right text-slate-300 tabular-nums">
                                {{ number_format($servicio['horas_planificadas'], 2, ',', '.') }} h
                            </td>

                            {{-- Horas realizadas --}}
                            <td class="px-2 py-2.5 text-right text-slate-300 tabular-nums">
                                {{ number_format($servicio['horas_realizadas'], 2, ',', '.') }} h
                            </td>

                            {{-- Horas facturables --}}
                            <td class="px-2 py-2.5 text-right font-semibold text-white tabular-nums">
                                {{ number_format($servicio['horas_facturables'], 2, ',', '.') }} h
                            </td>

                            {{-- Tarifa contractual --}}
                            <td class="px-2 py-2.5 text-right tabular-nums">

                                @if ($servicio['precio_hora'] !== null)

                                <span class="text-slate-300">
                                    {{ number_format($servicio['precio_hora'], 2, ',', '.') }} €/h
                                </span>

                                @else

                                <span class="text-amber-400">
                                    Sin tarifa
                                </span>

                                @endif

                            </td>

                            {{-- Modalidad contractual --}}
                            <td class="px-2 py-2.5 text-slate-400">

                                @switch($servicio['modalidad'])

                                @case('horas_reales')
                                Horas reales validadas
                                @break

                                @case('horas_planificadas')
                                Horas planificadas
                                @break

                                @default
                                Sin definir

                                @endswitch

                            </td>

                            {{-- Importe facturable --}}
                            <td @class([ 'px-2 py-2.5 text-right font-bold tabular-nums' , 'text-amber-400'=>
                                $servicio['facturacion_incompleta'],
                                'text-emerald-400' => !$servicio['facturacion_incompleta'],
                                ])>
                                {{ number_format($servicio['importe_facturable'], 2, ',', '.') }} €
                            </td>

                            {{-- Estado operativo y de facturación --}}
                            <td class="px-2 py-2.5">

                                @php
                                $estadoOperativo = match ($servicio['estado_servicio'] ?? null) {
                                'programado' => ['Programado', 'text-sky-400'],
                                'en_curso' => ['En curso', 'text-sky-400'],
                                'sin_cobertura' => ['Sin cobertura', 'text-rose-400'],
                                'cobertura_parcial' => ['Cobertura parcial', 'text-amber-400'],
                                'pendiente_registro' => ['Pendiente de registro', 'text-amber-400'],
                                'pendiente_validacion' => ['Pendiente de validación', 'text-amber-400'],
                                'registro_inconsistente' => ['Registro inconsistente', 'text-rose-400'],
                                'validado' => ['Validado', 'text-emerald-400'],
                                default => ['Sin determinar', 'text-slate-400'],
                                };
                                @endphp

                                <div class="space-y-1">

                                    {{-- Estado operativo --}}
                                    <div id="svc-estado-operativo-{{ $servicio['turno_id'] }}"
                                        class="text-xs font-semibold {{ $estadoOperativo[1] }}">

                                        {{ $estadoOperativo[0] }}

                                    </div>

                                    {{-- Estado económico --}}
                                    <div id="svc-estado-facturacion-{{ $servicio['turno_id'] }}" class="text-[10px] {{ $servicio['facturacion_incompleta']
                ? 'text-amber-400'
                : 'text-emerald-400' }}">

                                        {{ $servicio['facturacion_incompleta']
                                        ? 'Facturación incompleta'
                                        : 'Facturación completa' }}

                                    </div>

                                </div>

                            </td>

                        </tr>

                        {{-- Detalle desplegable del turno --}}
                        <tr wire:key="svc-expandido-{{ $servicio['turno_id'] }}"
                            x-show="turnoExpandido === {{ $servicio['turno_id'] }}" style="display: none;"
                            class="bg-slate-950/60">

                            <td colspan="13" class="px-6 py-3">

                                <div class="space-y-2">

                                    <h3 class="text-xs font-semibold text-indigo-300">
                                        Detalle de profesionales asignados
                                    </h3>

                                    @forelse ($servicio['profesionales'] as $profesional)

                                    <div wire:key="svc-profesional-{{ $profesional['asignacion_id'] }}"
                                        class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 bg-slate-900/80 border border-slate-800 rounded-lg p-3 whitespace-normal">

                                        <div>
                                            <p class="text-[10px] text-slate-400 uppercase">
                                                Profesional
                                            </p>

                                            <p class="text-xs font-semibold text-white mt-1">
                                                {{ $profesional['nombre_completo'] }}
                                            </p>
                                        </div>

                                        <div>
                                            <p class="text-[10px] text-slate-400 uppercase">
                                                Inicio real
                                            </p>

                                            <p class="text-xs text-white mt-1">
                                                {{ $profesional['inicio_real']
                                                ? \Carbon\Carbon::parse($profesional['inicio_real'])->format('d/m/Y
                                                H:i')
                                                : '—' }}
                                            </p>
                                        </div>

                                        <div>
                                            <p class="text-[10px] text-slate-400 uppercase">
                                                Fin real
                                            </p>

                                            <p class="text-xs text-white mt-1">
                                                {{ $profesional['fin_real']
                                                ? \Carbon\Carbon::parse($profesional['fin_real'])->format('d/m/Y H:i')
                                                : '—' }}
                                            </p>
                                        </div>

                                        <div>
                                            <p class="text-[10px] text-slate-400 uppercase">
                                                Descanso
                                            </p>

                                            <p class="text-xs text-white mt-1">
                                                {{ $profesional['descanso_minutos'] !== null
                                                ? $profesional['descanso_minutos'] . ' min'
                                                : '—' }}
                                            </p>
                                        </div>

                                        <div>
                                            <p class="text-[10px] text-slate-400 uppercase">
                                                Horas realizadas
                                            </p>

                                            <p class="text-xs font-semibold text-white mt-1">
                                                {{ number_format($profesional['horas_realizadas'], 2, ',', '.') }} h
                                            </p>
                                        </div>

                                        <div>
                                            <p class="text-[10px] text-slate-400 uppercase">
                                                Estado del registro
                                            </p>

                                            <div class="mt-1">

                                                @switch($profesional['estado_registro'])

                                                @case(\App\Models\RegistroHora::ESTADO_VALIDADO)

                                                <span class="text-xs text-emerald-400">
                                                    Validado
                                                </span>

                                                @break

                                                @case(\App\Models\RegistroHora::ESTADO_PENDIENTE)

                                                <span class="text-xs text-amber-400">
                                                    Pendiente de validación
                                                </span>

                                                @break

                                                @case(null)

                                                <span class="text-xs text-slate-400">
                                                    Sin registrar
                                                </span>

                                                @break

                                                @default

                                                <span class="text-xs text-slate-300">
                                                    {{ ucfirst(str_replace('_', ' ', $profesional['estado_registro']))
                                                    }}
                                                </span>

                                                @endswitch

                                            </div>
                                        </div>

                                    </div>

                                    @empty

                                    <p class="text-xs text-amber-400">
                                        No hay profesionales asignados.
                                    </p>

                                    @endforelse

                                </div>

                            </td>

                        </tr>

                        @empty

                        <tr>
                            <td colspan="13" class="px-4 py-8 text-center text-slate-400">

                                @if (trim($busqueda) !== '')
                                No se encontraron coincidencias para la búsqueda.
                                @else
                                No se encontraron servicios para los filtros seleccionados.
                                @endif

                            </td>
                        </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

            {{-- Controles de paginación --}}
            <div id="svc-paginacion"
                class="flex flex-wrap items-center justify-between gap-3 px-2 py-2.5 bg-slate-950/50 border-t border-slate-800">

                {{-- Información de resultados --}}
                <div class="text-xs text-slate-400">

                    @if ($totalServicios > 0)

                    Mostrando {{ ($paginaActual - 1) * $porPagina + 1 }}–{{ min($paginaActual * $porPagina,
                    $totalServicios) }} de {{ $totalServicios }} servicios

                    @else

                    Mostrando 0 servicios

                    @endif

                </div>

                <div class="flex flex-wrap items-center gap-3">

                    {{-- Cantidad de servicios por página --}}
                    <div class="flex items-center gap-2">

                        <label for="svc-por-pagina" class="text-[10px] text-slate-400">
                            Filas por página
                        </label>

                        <select id="svc-por-pagina" wire:model.live.number="porPagina"
                            class="bg-slate-900 border border-slate-700 rounded-lg px-2 py-1.5 text-xs text-white">

                            <option value="25">25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>

                        </select>

                    </div>

                    {{-- Navegación --}}
                    <div class="flex items-center gap-2">

                        <button type="button" wire:click="paginaAnterior" wire:loading.attr="disabled"
                            @disabled($paginaActual <=1)
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-700 text-xs text-slate-300 hover:bg-slate-800 hover:text-white transition disabled:opacity-30 disabled:cursor-not-allowed">

                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 18l-6-6 6-6" />

                            </svg>

                            Anterior

                        </button>

                        <span class="text-xs text-slate-400 whitespace-nowrap tabular-nums">
                            Página {{ $paginaActual }} de {{ $totalPaginas }}
                        </span>

                        <button type="button" wire:click="siguientePagina" wire:loading.attr="disabled"
                            @disabled($paginaActual>= $totalPaginas)
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-700
                            text-xs text-slate-300 hover:bg-slate-800 hover:text-white transition disabled:opacity-30
                            disabled:cursor-not-allowed">

                            Siguiente

                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 18l6-6-6-6" />

                            </svg>

                        </button>

                    </div>

                </div>

            </div>

        </div>

    </div>

    @else

    {{-- Estado inicial --}}
    <div class="bg-slate-900/80 rounded-2xl border border-slate-800 p-12 text-center shadow-xl">

        <div class="flex flex-col items-center gap-3">

            <div
                class="w-12 h-12 rounded-2xl bg-indigo-500/10 border border-indigo-500/20 flex items-center justify-center">

                <svg class="w-6 h-6 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h7l5 5v11a2 2 0 01-2 2z">
                    </path>

                </svg>

            </div>

            <p class="text-sm font-semibold text-slate-300">
                Generación de informes de servicios prestados
            </p>

            <p class="text-xs text-slate-400 max-w-md">
                Selecciona un proyecto y un período para consultar
                los servicios prestados y sus importes facturables.
            </p>

        </div>

    </div>

    @endif

</div>