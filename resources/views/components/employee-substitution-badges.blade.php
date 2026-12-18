@foreach($franjas->where('sustituto', true) as $franja)
    <span class="inline-flex w-fit flex-wrap items-center gap-1 px-2 py-1 rounded-full text-[10px] font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/30">
        Sustituido por {{ $franja['nombre'] }} · {{ $franja['horario'] }}
    </span>
@endforeach
