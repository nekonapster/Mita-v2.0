<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">

    <title>Informe de servicios prestados</title>

    <style>
        @page {
            margin: 30px 35px 45px 35px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9px;
            color: #1e293b;
        }

        h1 {
            font-size: 22px;
            margin: 0 0 5px;
            color: #0f172a;
        }

        h2 {
            font-size: 12px;
            margin: 24px 0 8px;
            color: #334155;
        }

        .header {
            border-bottom: 2px solid #334155;
            padding-bottom: 12px;
            margin-bottom: 15px;
        }

        .subtitle {
            color: #64748b;
            font-size: 10px;
        }

        .provisional {
            color: #92400e;
            font-size: 10px;
            font-weight: bold;
        }

        .metadata {
            margin-bottom: 16px;
            line-height: 1.8;
        }

        .warning {
            background: #fffbeb;
            border: 1px solid #f59e0b;
            padding: 10px;
            color: #92400e;
            margin: 12px 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        thead {
            display: table-header-group;
        }

        tr {
            page-break-inside: avoid;
        }

        th {
            background: #334155;
            color: white;
            text-align: left;
            padding: 7px 5px;
            font-size: 8px;
        }

        td {
            border-bottom: 1px solid #e2e8f0;
            padding: 7px 5px;
            vertical-align: top;
        }

        tbody tr:nth-child(even) {
            background: #f8fafc;
        }

        .number {
            text-align: right;
        }

        .center {
            text-align: center;
        }

        .total td {
            background: #e2e8f0;
            font-weight: bold;
        }

        .complete {
            color: #166534;
        }

        .incomplete {
            color: #92400e;
        }

        .footer {
            position: fixed;
            bottom: -25px;
            left: 0;
            right: 0;
            border-top: 1px solid #cbd5e1;
            padding-top: 6px;
            color: #64748b;
            font-size: 8px;
        }
    </style>
</head>

<body>

    <div class="header">
        <h1>Informe de servicios prestados</h1>

        <div class="subtitle">
            MiTa — Gestión de servicios y planificación
        </div>

        <p class="provisional">
            DOCUMENTO PROVISIONAL
        </p>
    </div>

    <div class="metadata">
        <strong>Cliente:</strong>
        {{ $proyecto->cliente->razon_social }}

        <br>

        <strong>Proyecto:</strong>
        {{ $proyecto->nombre }}

        <br>

        <strong>Período:</strong>
        {{ \Carbon\Carbon::parse($fechaDesde)->format('d/m/Y') }}
        —
        {{ \Carbon\Carbon::parse($fechaHasta)->format('d/m/Y') }}
    </div>

    @if ($informe['facturacion_incompleta'])
        <div class="warning">
            <strong>Facturación incompleta.</strong>
            Los importes reflejados son provisionales y están
            sujetos a la validación de los servicios,
            registros horarios y tarifas contractuales.
        </div>
    @endif

    <h2>1. Indicadores generales</h2>

    <table>
        <thead>
            <tr>
                <th>Turnos planificados</th>
                <th>Turnos prestados</th>
                <th>Plazas</th>
                <th>Profesionales</th>
                <th>Horas planificadas</th>
                <th>Horas realizadas</th>
                <th>Horas facturables</th>
                <th>Importe facturable</th>
            </tr>
        </thead>

        <tbody>
            <tr>
                <td>{{ $informe['turnos_planificados'] }}</td>
                <td>{{ $informe['turnos_prestados'] }}</td>
                <td>{{ $informe['plazas_requeridas'] }}</td>
                <td>{{ $informe['profesionales'] }}</td>

                <td>
                    {{ number_format($informe['horas_planificadas'], 2, ',', '.') }} h
                </td>

                <td>
                    {{ number_format($informe['horas_realizadas'], 2, ',', '.') }} h
                </td>

                <td>
                    {{ number_format($informe['horas_facturables'], 2, ',', '.') }} h
                </td>

                <td>
                    <strong>
                        {{ number_format($informe['importe_facturable'], 2, ',', '.') }} €
                    </strong>
                </td>
            </tr>
        </tbody>
    </table>

    <h2>2. Resumen por instalación y actividad</h2>

    <table>
        <thead>
            <tr>
                <th>Instalación</th>
                <th>Actividad</th>
                <th class="center">Turnos</th>
                <th class="center">Plazas</th>
                <th class="number">Planificadas</th>
                <th class="number">Realizadas</th>
                <th class="number">Facturables</th>
                <th class="number">Importe</th>
                <th>Estado</th>
            </tr>
        </thead>

        <tbody>
            @forelse ($informe['resumen'] as $grupo)
                <tr>
                    <td>{{ $grupo['instalacion'] }}</td>
                    <td>{{ $grupo['actividad'] }}</td>

                    <td class="center">
                        {{ $grupo['turnos_planificados'] }}
                    </td>

                    <td class="center">
                        {{ $grupo['plazas_requeridas'] }}
                    </td>

                    <td class="number">
                        {{ number_format($grupo['horas_planificadas'], 2, ',', '.') }}
                    </td>

                    <td class="number">
                        {{ number_format($grupo['horas_realizadas'], 2, ',', '.') }}
                    </td>

                    <td class="number">
                        {{ number_format($grupo['horas_facturables'], 2, ',', '.') }}
                    </td>

                    <td class="number">
                        {{ number_format($grupo['importe_facturable'], 2, ',', '.') }} €
                    </td>

                    <td class="{{ $grupo['facturacion_incompleta'] ? 'incomplete' : 'complete' }}">
                        {{ $grupo['facturacion_incompleta'] ? 'Incompleto' : 'Completo' }}
                    </td>
                </tr>

            @empty
                <tr>
                    <td colspan="9" class="center">
                        No existen servicios en el período seleccionado.
                    </td>
                </tr>
            @endforelse

            <tr class="total">
                <td colspan="2">TOTAL</td>

                <td class="center">
                    {{ $informe['turnos_planificados'] }}
                </td>

                <td class="center">
                    {{ $informe['plazas_requeridas'] }}
                </td>

                <td class="number">
                    {{ number_format($informe['horas_planificadas'], 2, ',', '.') }}
                </td>

                <td class="number">
                    {{ number_format($informe['horas_realizadas'], 2, ',', '.') }}
                </td>

                <td class="number">
                    {{ number_format($informe['horas_facturables'], 2, ',', '.') }}
                </td>

                <td class="number">
                    {{ number_format($informe['importe_facturable'], 2, ',', '.') }} €
                </td>

                <td></td>
            </tr>
        </tbody>
    </table>

    <h2>3. Detalle de servicios</h2>

    <table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Instalación</th>
                <th>Actividad</th>
                <th>Plazas</th>
                <th>Planif.</th>
                <th>Realizadas</th>
                <th>Facturables</th>
                <th>Tarifa €/h</th>
                <th>Modalidad</th>
                <th>Importe</th>
                <th>Estado</th>
            </tr>
        </thead>

        <tbody>

            @forelse ($informe['detalle'] as $servicio)

                @php
                    $estado = match ($servicio['estado_servicio'] ?? null) {
                        'programado' => 'Programado',
                        'en_curso' => 'En curso',
                        'sin_cobertura' => 'Sin cobertura',
                        'cobertura_parcial' => 'Cobertura parcial',
                        'pendiente_registro' => 'Pendiente de registro',
                        'pendiente_validacion' => 'Pendiente de validación',
                        'registro_inconsistente' => 'Registro inconsistente',
                        'validado' => 'Validado',
                        default => 'Sin determinar',
                    };

                    $modalidad = match ($servicio['modalidad']) {
                        'horas_reales' => 'Horas reales',
                        'horas_planificadas' => 'Horas planificadas',
                        default => 'Sin definir',
                    };
                @endphp

                <tr>
                    <td>
                        {{ \Carbon\Carbon::parse($servicio['fecha'])->format('d/m/Y') }}
                    </td>

                    <td>{{ $servicio['instalacion'] }}</td>

                    <td>{{ $servicio['actividad'] }}</td>

                    <td class="center">
                        {{ $servicio['plazas_requeridas'] }}
                    </td>

                    <td class="number">
                        {{ number_format($servicio['horas_planificadas'], 2, ',', '.') }}
                    </td>

                    <td class="number">
                        {{ number_format($servicio['horas_realizadas'], 2, ',', '.') }}
                    </td>

                    <td class="number">
                        {{ number_format($servicio['horas_facturables'], 2, ',', '.') }}
                    </td>

                    <td class="number">
                        {{ $servicio['precio_hora'] !== null
                            ? number_format($servicio['precio_hora'], 2, ',', '.')
                            : 'Sin tarifa' }}
                    </td>

                    <td>{{ $modalidad }}</td>

                    <td class="number">
                        {{ number_format($servicio['importe_facturable'], 2, ',', '.') }} €
                    </td>

                    <td>
                        {{ $estado }}

                        <br>

                        <span class="{{ $servicio['facturacion_incompleta'] ? 'incomplete' : 'complete' }}">
                            {{ $servicio['facturacion_incompleta']
                                ? 'Facturación incompleta'
                                : 'Facturación completa' }}
                        </span>
                    </td>
                </tr>

            @empty
                <tr>
                    <td colspan="11" class="center">
                        No existen servicios para mostrar.
                    </td>
                </tr>
            @endforelse

        </tbody>
    </table>

    <div class="footer">
        MiTa — Informe de servicios prestados |
        Documento provisional. No constituye una certificación definitiva.
    </div>

</body>

</html>