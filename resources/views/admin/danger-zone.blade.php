@component('layouts.app', ['title' => 'Zona de peligro'])
<div class="mx-auto max-w-3xl space-y-5">
    <div>
        <h1 class="text-xl font-black text-white">Zona de peligro</h1>
        <p class="text-sm text-slate-400">{{ config('app.name') }} · {{ request()->getHost() }}</p>
    </div>

    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-rose-500/30 p-4 text-rose-400">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <section class="space-y-3 rounded-xl border border-slate-700 bg-slate-900 p-5">
        <h2 class="font-bold text-white">{{ $state->suspended_at ? 'Instalación suspendida' : 'Instalación activa' }}</h2>
        <p class="text-sm text-slate-300">La suspensión bloquea el uso de este despliegue de MiTa. Podés reanudarlo desde esta pantalla.</p>
        <form method="post" action="{{ route('admin.danger-zone.update') }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <input type="hidden" name="action" value="{{ $state->suspended_at ? 'reanudar' : 'suspender' }}">
            <label class="grid gap-1 text-sm text-slate-300">
                Tu contraseña
                <input type="password" name="password" required autocomplete="current-password"
                    class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100">
            </label>
            <button type="submit" class="rounded-lg border border-slate-600 px-4 py-2 text-sm text-slate-100">
                {{ $state->suspended_at ? 'Reanudar MiTa' : 'Suspender MiTa' }}
            </button>
        </form>
    </section>

    <section class="space-y-3 rounded-xl border border-rose-500/40 bg-slate-900 p-5">
        <h2 class="font-bold text-white">Vaciar datos de MiTa</h2>
        <p class="text-sm text-slate-300">Elimina de forma irreversible los datos del despliegue actual, sus catálogos y las demás cuentas. Conserva tu cuenta y el catálogo de roles.</p>
        <p class="text-sm text-slate-300">La base externa de MiTaClock tiene su propio ciclo de borrado.</p>
        @if ($state->suspended_at)
            <form method="post" action="{{ route('admin.danger-zone.update') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="action" value="vaciar">
                <label class="grid max-w-sm gap-1 text-sm text-slate-300">
                    Tu contraseña
                    <input type="password" name="password" required autocomplete="current-password"
                        class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100">
                </label>
                <label class="grid max-w-sm gap-1 text-sm text-slate-300">
                    Escribí confirmar vaciado
                    <input type="text" name="confirmation" required autocomplete="off"
                        class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100">
                </label>
                <button type="submit" class="rounded-lg bg-rose-700 px-4 py-2 text-sm font-bold text-white">
                    Vaciar datos
                </button>
            </form>
        @else
            <p class="text-sm text-slate-400">Suspendé la instalación para habilitar el vaciado.</p>
        @endif
    </section>
</div>
@endcomponent
