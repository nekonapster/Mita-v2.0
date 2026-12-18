<div class="space-y-6">

    <!-- Cabecera -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">

        <div>
            <h1 class="text-xl font-black text-white flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-indigo-400"></span>
                Control Económico · Tarifas de Facturación
            </h1>

            <p class="text-xs text-slate-400 mt-1">
                Gestión de las tarifas contractuales aplicables
                a los servicios prestados.
            </p>
        </div>

        @can('create', \App\Models\TarifaFacturacion::class)

        <button type="button" wire:click="abrirModalCrear"
            class="px-4 py-2 rounded-xl text-xs font-semibold bg-indigo-600 hover:bg-indigo-500 text-white shadow-md transition flex items-center gap-1.5 shrink-0">

            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4">
                </path>
            </svg>

            Nueva tarifa
        </button>

        @else

        <span class="px-3 py-1.5 rounded-lg text-xs bg-slate-800 text-slate-400 border border-slate-700">
            Solo lectura
        </span>

        @endcan
    </div>

    <!-- Mensaje de confirmación -->
    @if (session()->has('success'))
    <div role="alert" role="status" class="p-3 bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 rounded-xl text-xs">

        ✓ {{ session('success') }}

    </div>
    @endif

    <!-- Filtros -->
    <div class="bg-slate-900/80 p-4 rounded-2xl border border-slate-800 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">

        <div>
            <label for="filtro-proyecto" class="block text-slate-400 mb-1 font-medium">
                Filtrar por proyecto
            </label>

            <select id="filtro-proyecto" wire:model.live.number="proyectoFiltro"
                class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-cyan-500">

                <option value="">Todos los proyectos</option>

                @foreach ($proyectos as $proyecto)
                <option value="{{ $proyecto->id }}">
                    {{ $proyecto->nombre }}
                </option>
                @endforeach

            </select>
        </div>

        <div>
            <label for="filtro-actividad" class="block text-slate-400 mb-1 font-medium">
                Filtrar por actividad
            </label>

            <select id="filtro-actividad" wire:model.live.number="actividadFiltro"
                class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-cyan-500">

                <option value="">Todas las actividades</option>

                @foreach ($actividades as $actividad)
                <option value="{{ $actividad->id }}">
                    {{ $actividad->nombre }}
                </option>
                @endforeach

            </select>
        </div>

    </div>

    <!-- Tabla de tarifas -->
    <div class="bg-slate-900/80 rounded-2xl border border-slate-800 overflow-hidden shadow-xl text-xs">

        <div class="overflow-x-auto">

            <table class="w-full text-left">

                <thead
                    class="bg-slate-950/70 border-b border-slate-800 text-[11px] uppercase tracking-wider text-slate-400">

                    <tr>
                        <th class="px-5 py-3.5">Proyecto</th>
                        <th class="px-5 py-3.5">Actividad</th>
                        <th class="px-5 py-3.5">Modalidad</th>
                        <th class="px-5 py-3.5">Precio/hora</th>
                        <th class="px-5 py-3.5">Desde</th>
                        <th class="px-5 py-3.5">Hasta</th>

                        @can('create', \App\Models\TarifaFacturacion::class)
                        <th class="px-5 py-3.5 text-right">Acciones</th>
                        @endcan
                    </tr>

                </thead>

                <tbody class="divide-y divide-slate-800/60 text-slate-300">

                    @forelse ($tarifas as $tarifa)

                    <tr wire:key="tarifa-facturacion-{{ $tarifa->id }}" class="hover:bg-slate-800/40 transition">

                        <td class="px-5 py-3.5 font-bold text-white">
                            {{ $tarifa->proyecto->nombre }}
                        </td>

                        <td class="px-5 py-3.5">
                            {{ $tarifa->actividad->nombre }}
                        </td>

                        <td class="px-5 py-3.5 whitespace-nowrap">

                            @if ($tarifa->modalidad === 'horas_reales')

                            <span
                                class="px-2 py-1 rounded-lg text-[10px] font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                                Horas reales
                            </span>

                            @else

                            <span
                                class="px-2 py-1 rounded-lg text-[10px] font-semibold bg-indigo-500/10 text-indigo-400 border border-indigo-500/20">
                                Horas planificadas
                            </span>

                            @endif

                        </td>

                        <td class="px-5 py-3.5 whitespace-nowrap">
                            <span class="text-sm font-black text-white">
                                {{ number_format((float) $tarifa->precio_hora, 2, ',', '.') }} €
                            </span>
                            <span class="text-[10px] text-slate-400">/ hora</span>
                        </td>

                        <td class="px-5 py-3.5 whitespace-nowrap">
                            {{ $tarifa->fecha_inicio->format('d/m/Y') }}
                        </td>

                        <td class="px-5 py-3.5 whitespace-nowrap">

                            @if ($tarifa->fecha_fin)
                            {{ $tarifa->fecha_fin->format('d/m/Y') }}
                            @else
                            <span class="text-slate-400">
                                Sin vencimiento
                            </span>
                            @endif

                        </td>

                        @can('create', \App\Models\TarifaFacturacion::class)

                        <td class="px-5 py-3.5 text-right whitespace-nowrap">

                            @can('update', $tarifa)

                            <button type="button" wire:click="abrirModalEditar({{ $tarifa->id }})"
                                class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 font-medium text-[11px] transition">

                                Editar

                            </button>

                            @endcan

                            @can('delete', $tarifa)
                                <button type="button" wire:click="eliminar({{ $tarifa->id }})"
                                    wire:confirm="¿Eliminar esta tarifa de facturación? Los informes que se vuelvan a generar usarán las tarifas vigentes que queden."
                                    wire:loading.attr="disabled"
                                    class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-rose-900/40 text-rose-400 font-medium text-[11px] transition">
                                    Eliminar
                                </button>
                            @endcan

                        </td>

                        @endcan

                    </tr>

                    @empty

                    <tr>
                        <td colspan="{{ auth()->user()->can('create', \App\Models\TarifaFacturacion::class) ? 7 : 6 }}"
                            class="px-5 py-12 text-center">

                            <div class="flex flex-col items-center gap-3">

                                <div
                                    class="w-12 h-12 rounded-2xl bg-indigo-500/10 border border-indigo-500/20 flex items-center justify-center">

                                    <svg class="w-6 h-6 text-indigo-400" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">

                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h7l5 5v11a2 2 0 01-2 2z">
                                        </path>

                                    </svg>

                                </div>

                                <p class="text-sm font-semibold text-slate-300">
                                    No hay tarifas de facturación registradas.
                                </p>

                                <p class="text-xs text-slate-500 max-w-md">
                                    No se encontraron tarifas para los
                                    filtros seleccionados.
                                    Las tarifas contractuales permiten
                                    calcular los importes de los servicios prestados.
                                </p>

                            </div>

                        </td>
                    </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        @if ($tarifas->hasPages())
        <div class="p-4 border-t border-slate-800">
            {{ $tarifas->links() }}
        </div>
        @endif

    </div>

    {{-- Modal Crear / Editar --}}
    @if ($modalOpen)

    <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4"
        role="dialog" aria-modal="true" aria-labelledby="tarifa-modal-titulo">

        <div
            class="bg-slate-900 border border-slate-800 rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl relative text-xs">

            <div class="mb-5">

                <h3 id="tarifa-modal-titulo" class="text-base font-bold text-white">

                    {{ $tarifaId
                    ? 'Editar tarifa de facturación'
                    : 'Crear tarifa de facturación' }}

                </h3>

                <p class="text-xs text-slate-400 mt-1">
                    Definí las condiciones económicas del servicio contratado.
                </p>

            </div>

            <form wire:submit="guardar" class="space-y-4">

                <!-- Proyecto -->
                <div>

                    <label for="tarifa-proyecto" class="block text-slate-300 font-medium mb-1">
                        Proyecto *
                    </label>

                    <select id="tarifa-proyecto" wire:model="proyecto_id"
                        class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-cyan-500">

                        <option value="">Seleccionar proyecto</option>

                        @foreach ($proyectos as $proyecto)
                        <option value="{{ $proyecto->id }}">
                            {{ $proyecto->nombre }}
                        </option>
                        @endforeach

                    </select>

                    @error('proyecto_id')
                    <span class="block mt-1 text-rose-400 text-[11px]">
                        {{ $message }}
                    </span>
                    @enderror

                </div>

                <!-- Actividad -->
                <div>

                    <label for="tarifa-actividad" class="block text-slate-300 font-medium mb-1">
                        Actividad *
                    </label>

                    <select id="tarifa-actividad" wire:model="actividad_id"
                        class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-cyan-500">

                        <option value="">Seleccionar actividad</option>

                        @foreach ($actividades as $actividad)
                        <option value="{{ $actividad->id }}">
                            {{ $actividad->nombre }}
                        </option>
                        @endforeach

                    </select>

                    @error('actividad_id')
                    <span class="block mt-1 text-rose-400 text-[11px]">
                        {{ $message }}
                    </span>
                    @enderror

                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                    <!-- Precio por hora -->
                    <div>

                        <label for="tarifa-precio" class="block text-slate-300 font-medium mb-1">
                            Precio por hora (€) *
                        </label>

                        <input id="tarifa-precio" type="number" min="0" max="99999999.99" step="0.01"
                            wire:model="precio_hora" placeholder="0.00"
                            class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-cyan-500 font-mono text-sm">

                        @error('precio_hora')
                        <span class="block mt-1 text-rose-400 text-[11px]">
                            {{ $message }}
                        </span>
                        @enderror

                    </div>

                    <!-- Modalidad -->
                    <div>

                        <label for="tarifa-modalidad" class="block text-slate-300 font-medium mb-1">
                            Modalidad *
                        </label>

                        <select id="tarifa-modalidad" wire:model="modalidad"
                            class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-cyan-500">

                            <option value="horas_reales">
                                Horas reales
                            </option>

                            <option value="horas_planificadas">
                                Horas planificadas
                            </option>

                        </select>

                        @error('modalidad')
                        <span class="block mt-1 text-rose-400 text-[11px]">
                            {{ $message }}
                        </span>
                        @enderror

                    </div>

                    <!-- Vigencia desde -->
                    <div>

                        <label for="tarifa-inicio" class="block text-slate-300 font-medium mb-1">
                            Vigencia desde *
                        </label>

                        <input id="tarifa-inicio" type="date" wire:model="fecha_inicio"
                            class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-cyan-500">

                        @error('fecha_inicio')
                        <span class="block mt-1 text-rose-400 text-[11px]">
                            {{ $message }}
                        </span>
                        @enderror

                    </div>

                    <!-- Vigencia hasta -->
                    <div>

                        <label for="tarifa-fin" class="block text-slate-300 font-medium mb-1">
                            Vigencia hasta (opcional)
                        </label>

                        <input id="tarifa-fin" type="date" wire:model="fecha_fin"
                            class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-cyan-500">

                        <p class="text-[10px] text-slate-500 mt-1">
                            Dejar vacío si no tiene vencimiento.
                        </p>

                        @error('fecha_fin')
                        <span class="block mt-1 text-rose-400 text-[11px]">
                            {{ $message }}
                        </span>
                        @enderror

                    </div>

                </div>

                <!-- Observaciones -->
                <div>

                    <label for="tarifa-observaciones" class="block text-slate-300 font-medium mb-1">
                        Observaciones
                    </label>

                    <textarea id="tarifa-observaciones" wire:model="observaciones" rows="3" maxlength="500"
                        placeholder="Condiciones contractuales, referencias o aclaraciones..."
                        class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-cyan-500"></textarea>

                    @error('observaciones')
                    <span class="block mt-1 text-rose-400 text-[11px]">
                        {{ $message }}
                    </span>
                    @enderror

                </div>

                <p class="text-[10px] text-slate-500">
                    * Campos obligatorios.
                </p>

                <!-- Acciones -->
                <div class="flex items-center justify-end gap-2 pt-4 border-t border-slate-800">

                    <button type="button" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardar"
                        class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 transition">

                        Cancelar

                    </button>

                    <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                        class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold transition disabled:opacity-50">

                        <span wire:loading.remove wire:target="guardar">
                            Guardar tarifa
                        </span>

                        <span wire:loading wire:target="guardar">
                            Guardando...
                        </span>

                    </button>

                </div>

            </form>

        </div>

    </div>

    @endif

</div>