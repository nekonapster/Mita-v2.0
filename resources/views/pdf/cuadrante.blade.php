<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Cuadrante de personal</title>
    <style>
        @page { margin: 28pt 34pt; }
        body { font: 9pt/1.2 DejaVu Sans, sans-serif; color: #172539; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        th, td { padding: 6pt; text-align: left; vertical-align: top; }
        .pagina-nueva { page-break-before: always; }
        .encabezado { padding: 0 0 12pt; font-weight: normal; }
        .encabezado p { margin: 0 0 4pt; }
        .titulo { font-size: 15pt; font-weight: bold; }
        .periodo, .fecha, .horario { color: #42586b; }
        .dia, td { border-left: 1px solid #d5e0e9; border-right: 1px solid #d5e0e9; }
        .dia { width: 14.28%; background: #e8f0f6; border-top: 1px solid #d5e0e9; border-bottom: 1px solid #d5e0e9; }
        .dia .fecha { display: block; font-size: 8pt; font-weight: normal; }
        .fuera { background: #f0f2f4; color: #667789; }
        td { height: 28pt; overflow-wrap: break-word; }
        tbody tr:last-child td { border-bottom: 1px solid #d5e0e9; }
        .franja { padding: 4pt; background: #f1f6fa; border-left: 2pt solid #256f92; }
        .nombre { font-weight: bold; }
        .horario { margin-top: 2pt; font-size: 8pt; }
        .mensual .dia { padding: 3pt 5pt; font-size: 8pt; }
        .mensual td { height: 22pt; padding: 3pt 5pt; }
        .mensual .franja { padding: 2pt 3pt; font-size: 8pt; }
        .mensual .horario { margin-top: 0; font-size: 7pt; }
    </style>
</head>
<body>
@forelse ($paginas as $pagina)
    <table class="{{ $loop->first ? '' : 'pagina-nueva' }} {{ $mensual ? 'mensual' : '' }}">
        <thead>
            <tr>
                <th colspan="7" class="encabezado">
                    <p class="periodo">Cuadrante de personal &nbsp; / &nbsp; {{ $fechaInicio->format('d/m/Y') }} al {{ $fechaFin->format('d/m/Y') }}</p>
                    <p class="titulo">{{ $pagina['instalacion'] }}</p>
                    @if ($pagina['proyecto'])
                        <p>{{ $pagina['proyecto'] }}</p>
                    @endif
                </th>
            </tr>
            @if ($mensual)
        </thead>
            @endif
        @foreach ($pagina['semanas'] as $dias)
            @php $filas = max(1, $dias->max(fn ($dia) => $dia['franjas']->count())); @endphp
            @if ($mensual)
        <tbody>
            @endif
            <tr>
                @foreach ($dias as $dia)
                    @php $fecha = $dia['fecha']; @endphp
                    <th class="dia {{ $fecha->lt($fechaInicio) || $fecha->gt($fechaFin) ? 'fuera' : '' }}">
                        {{ ucfirst($fecha->copy()->locale('es')->isoFormat('dddd')) }}
                        <span class="fecha">{{ $fecha->format('d/m') }}</span>
                    </th>
                @endforeach
            </tr>
            @unless ($mensual)
        </thead>
        <tbody>
            @endunless
            @for ($fila = 0; $fila < $filas; $fila++)
                <tr>
                    @foreach ($dias as $dia)
                        @php $franja = $dia['franjas']->get($fila); @endphp
                        <td class="{{ $dia['fecha']->lt($fechaInicio) || $dia['fecha']->gt($fechaFin) ? 'fuera' : '' }}">
                            @if ($franja)
                                <div class="franja">
                                    <div class="nombre">{{ $franja['nombre'] }}</div>
                                    <div class="horario">{{ $franja['horario'] }}</div>
                                </div>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endfor
        </tbody>
        @endforeach
    </table>
@empty
    <h1>Cuadrante de personal</h1>
    <p>{{ $fechaInicio->format('d/m/Y') }} al {{ $fechaFin->format('d/m/Y') }}</p>
    <p>No hay turnos para el período y los filtros seleccionados.</p>
@endforelse
</body>
</html>
