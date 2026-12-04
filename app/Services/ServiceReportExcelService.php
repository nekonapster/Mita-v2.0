<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ServiceReportExcelService
{
    public function generarLibro(
        array $informe,
        string $cliente,
        string $proyecto,
        string $fechaDesde,
        string $fechaHasta
    ): Spreadsheet {
        $libro = new Spreadsheet();

        // Hoja de resumen.
        $resumen = $libro->getActiveSheet();

        $resumen->setTitle('Resumen');

        $resumen->setCellValue(
            'A1',
            'Informe de servicios prestados'
        );

        $resumen->setCellValue(
            'A2',
            'DOCUMENTO PROVISIONAL'
        );
        // Datos identificativos del informe.
        $resumen->setCellValue('A4', 'Cliente');
        $resumen->setCellValue('A5', 'Proyecto');
        $resumen->setCellValue('A6', 'Período');
        $resumen->setCellValue('A7', 'Estado');

        $resumen->setCellValueExplicit(
            'B4',
            $cliente,
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
        );

        $resumen->setCellValueExplicit(
            'B5',
            $proyecto,
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
        );

        $resumen->setCellValue(
            'B6',
            \Carbon\Carbon::parse($fechaDesde)->format('d/m/Y')
                . ' - '
                . \Carbon\Carbon::parse($fechaHasta)->format('d/m/Y')
        );

        $resumen->setCellValue(
            'B7',
            $informe['facturacion_incompleta']
                ? 'Facturación incompleta'
                : 'Facturación completa'
        );

        // Indicadores generales.
        $resumen->setCellValue('A9', 'Indicadores generales');
        $resumen->setCellValue('B9', 'Valor');

        $indicadores = [
            10 => ['Turnos planificados', 'turnos_planificados'],
            11 => ['Turnos prestados', 'turnos_prestados'],
            12 => ['Plazas requeridas', 'plazas_requeridas'],
            13 => ['Profesionales', 'profesionales'],
            14 => ['Horas planificadas', 'horas_planificadas'],
            15 => ['Horas realizadas', 'horas_realizadas'],
            16 => ['Horas facturables', 'horas_facturables'],
            17 => ['Importe facturable', 'importe_facturable'],
        ];

        foreach ($indicadores as $fila => [$etiqueta, $clave]) {
            $resumen->setCellValue("A{$fila}", $etiqueta);

            $resumen->setCellValueExplicit(
                "B{$fila}",
                $informe[$clave],
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
            );
        }

        // Formatos numéricos.
        $resumen->getStyle('B10:B13')
            ->getNumberFormat()
            ->setFormatCode('0');

        $resumen->getStyle('B14:B16')
            ->getNumberFormat()
            ->setFormatCode('#,##0.00');

        $resumen->getStyle('B17')
            ->getNumberFormat()
            ->setFormatCode('#,##0.00 "€"');

        // Resumen agrupado por instalación y actividad.
        $resumen->setCellValue(
            'A19',
            'Resumen por instalación y actividad'
        );

        $resumen->fromArray([
            'Instalación',
            'Actividad',
            'Turnos',
            'Plazas',
            'Horas planificadas',
            'Horas realizadas',
            'Horas facturables',
            'Importe facturable',
            'Estado',
        ], null, 'A20');

        $fila = 21;

        $columnasNumericas = [
            'C' => 'turnos_planificados',
            'D' => 'plazas_requeridas',
            'E' => 'horas_planificadas',
            'F' => 'horas_realizadas',
            'G' => 'horas_facturables',
            'H' => 'importe_facturable',
        ];

        foreach ($informe['resumen'] as $grupo) {
            $resumen->setCellValueExplicit(
                "A{$fila}",
                $grupo['instalacion'],
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
            );

            $resumen->setCellValueExplicit(
                "B{$fila}",
                $grupo['actividad'],
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
            );

            foreach ($columnasNumericas as $columna => $clave) {
                $resumen->setCellValueExplicit(
                    "{$columna}{$fila}",
                    $grupo[$clave],
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
                );
            }

            $resumen->setCellValue(
                "I{$fila}",
                $grupo['facturacion_incompleta']
                    ? 'Incompleto'
                    : 'Completo'
            );

            $fila++;
        }

        // Totales generales del informe.
        $resumen->setCellValue("A{$fila}", 'TOTAL');

        foreach ($columnasNumericas as $columna => $clave) {
            $resumen->setCellValueExplicit(
                "{$columna}{$fila}",
                $informe[$clave],
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
            );
        }

        // Formatos numéricos del resumen agrupado.
        $resumen->getStyle("C21:D{$fila}")
            ->getNumberFormat()
            ->setFormatCode('0');

        $resumen->getStyle("E21:G{$fila}")
            ->getNumberFormat()
            ->setFormatCode('#,##0.00');

        $resumen->getStyle("H21:H{$fila}")
            ->getNumberFormat()
            ->setFormatCode('#,##0.00 "€"');

        // Destacar la fila de totales.
        $resumen->getStyle("A{$fila}:I{$fila}")
            ->getFont()
            ->setBold(true);

        // Hoja de detalle.
        $detalle = $libro->createSheet();

        $detalle->setTitle('Detalle de servicios');

        $detalle->setCellValue('A1', 'Detalle de servicios');
        $detalle->setCellValue('A2', 'DOCUMENTO PROVISIONAL');

        $detalle->fromArray([
            'Fecha',
            'Instalación',
            'Actividad',
            'Categoría',
            'Plazas',
            'Horas planificadas',
            'Horas realizadas',
            'Horas facturables',
            'Tarifa €/h',
            'Modalidad',
            'Importe facturable',
            'Estado operativo',
            'Estado de facturación',
        ], null, 'A4');

        $filaDetalle = 5;

        foreach ($informe['detalle'] as $servicio) {
            // Fecha nativa de Excel.
            $detalle->setCellValueExplicit(
                "A{$filaDetalle}",
                \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(
                    new \DateTimeImmutable($servicio['fecha'])
                ),
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
            );

            // Modalidad contractual.
            $modalidad = match ($servicio['modalidad']) {
                'horas_reales' => 'Horas reales validadas',
                'horas_planificadas' => 'Horas planificadas',
                default => 'Sin definir',
            };

            // Estado operativo.
            $estadoOperativo = match ($servicio['estado_servicio'] ?? null) {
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

            $estadoFacturacion = $servicio['facturacion_incompleta']
                ? 'Facturación incompleta'
                : 'Facturación completa';

            // Celdas de texto protegidas frente a fórmulas.
            $textos = [
                'B' => $servicio['instalacion'],
                'C' => $servicio['actividad'],
                'D' => $servicio['categoria'] ?? '',
                'J' => $modalidad,
                'L' => $estadoOperativo,
                'M' => $estadoFacturacion,
            ];

            foreach ($textos as $columna => $valor) {
                $detalle->setCellValueExplicit(
                    "{$columna}{$filaDetalle}",
                    $valor,
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                );
            }

            // Celdas numéricas.
            $numericos = [
                'E' => $servicio['plazas_requeridas'],
                'F' => $servicio['horas_planificadas'],
                'G' => $servicio['horas_realizadas'],
                'H' => $servicio['horas_facturables'],
                'I' => $servicio['precio_hora'],
                'K' => $servicio['importe_facturable'],
            ];

            foreach ($numericos as $columna => $valor) {
                // Una tarifa inexistente debe permanecer vacía.
                if ($valor === null) {
                    continue;
                }

                $detalle->setCellValueExplicit(
                    "{$columna}{$filaDetalle}",
                    $valor,
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
                );
            }

            $filaDetalle++;
        }

        // Aplicar formatos únicamente si existen servicios.
        if ($filaDetalle > 5) {
            $ultimaFila = $filaDetalle - 1;

            $detalle->getStyle("A5:A{$ultimaFila}")
                ->getNumberFormat()
                ->setFormatCode('dd/mm/yyyy');

            $detalle->getStyle("E5:E{$ultimaFila}")
                ->getNumberFormat()
                ->setFormatCode('0');

            $detalle->getStyle("F5:H{$ultimaFila}")
                ->getNumberFormat()
                ->setFormatCode('#,##0.00');

            $detalle->getStyle("I5:I{$ultimaFila}")
                ->getNumberFormat()
                ->setFormatCode('#,##0.00 "€"');

            $detalle->getStyle("K5:K{$ultimaFila}")
                ->getNumberFormat()
                ->setFormatCode('#,##0.00 "€"');
        }

        // Estilo corporativo de los encabezados.
        $estiloEncabezado = [
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 11,
            ],
            'fill' => [
                'fillType' =>
                \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '334155'],
            ],
            'alignment' => [
                'vertical' =>
                \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ];

        // Estilo de los títulos principales.
        $estiloTitulo = [
            'font' => [
                'bold' => true,
                'size' => 18,
                'color' => ['rgb' => '334155'],
            ],
        ];

        // Estilo del aviso de documento provisional.
        $estiloProvisional = [
            'font' => [
                'bold' => true,
                'size' => 10,
                'color' => ['rgb' => '92400E'],
            ],
        ];

        // Formato general de ambas hojas.
        foreach ([$resumen, $detalle] as $hoja) {
            $hoja->setShowGridlines(false);

            $hoja->getStyle('A1')
                ->applyFromArray($estiloTitulo);

            $hoja->getStyle('A2')
                ->applyFromArray($estiloProvisional);

            $hoja->getRowDimension(1)->setRowHeight(32);
            $hoja->getRowDimension(2)->setRowHeight(22);

            $hoja->getDefaultRowDimension()->setRowHeight(20);
        }

        // ==========================================
        // FORMATO DE LA HOJA RESUMEN
        // ==========================================

        $resumen->mergeCells('A1:I1');
        $resumen->mergeCells('A2:I2');
        $resumen->mergeCells('A19:I19');

        foreach (range(4, 7) as $filaIdentificacion) {
            $resumen->mergeCells(
                "B{$filaIdentificacion}:I{$filaIdentificacion}"
            );
        }

        $resumen->getStyle('A4:A7')->getFont()->setBold(true);

        $resumen->getStyle('A9:B9')
            ->applyFromArray($estiloEncabezado);

        $resumen->getStyle('A20:I20')
            ->applyFromArray($estiloEncabezado);

        $resumen->getRowDimension(9)->setRowHeight(26);
        $resumen->getRowDimension(20)->setRowHeight(36);

        $resumen->getStyle('A19')
            ->getFont()
            ->setBold(true)
            ->setSize(13);

        // Destacar el importe facturable.
        $resumen->getStyle('A17:B17')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => '334155'],
            ],
            'fill' => [
                'fillType' =>
                \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2E8F0'],
            ],
        ]);

        // Destacar el estado general de facturación.
        $resumen->getStyle('B7')->getFont()
            ->setBold(true)
            ->getColor()
            ->setRGB(
                $informe['facturacion_incompleta']
                    ? 'B45309'
                    : '166534'
            );

        // Destacar la fila TOTAL.
        $resumen->getStyle("A{$fila}:I{$fila}")
            ->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
                'fill' => [
                    'fillType' =>
                    \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ]);

        // Anchuras de las columnas del resumen.
        $anchurasResumen = [
            'A' => 36,
            'B' => 36,
            'C' => 12,
            'D' => 12,
            'E' => 18,
            'F' => 18,
            'G' => 18,
            'H' => 20,
            'I' => 16,
        ];

        foreach ($anchurasResumen as $columna => $anchura) {
            $resumen->getColumnDimension($columna)
                ->setWidth($anchura);
        }

        // ==========================================
        // FORMATO DE LA HOJA DETALLE
        // ==========================================

        $detalle->mergeCells('A1:M1');
        $detalle->mergeCells('A2:M2');

        $detalle->getStyle('A4:M4')
            ->applyFromArray($estiloEncabezado);

        $detalle->getRowDimension(4)->setRowHeight(36);

        // Anchuras de las columnas del detalle.
        $anchurasDetalle = [
            'A' => 15,
            'B' => 36,
            'C' => 36,
            'D' => 26,
            'E' => 10,
            'F' => 18,
            'G' => 18,
            'H' => 18,
            'I' => 15,
            'J' => 26,
            'K' => 20,
            'L' => 28,
            'M' => 28,
        ];

        foreach ($anchurasDetalle as $columna => $anchura) {
            $detalle->getColumnDimension($columna)
                ->setWidth($anchura);
        }

        // Inmovilizar los encabezados.
        $detalle->freezePane('A5');

        // Incorporar filtros nativos de Excel.
        $ultimaFilaDetalle = max(4, $filaDetalle - 1);

        $detalle->setAutoFilter("A4:M{$ultimaFilaDetalle}");

        // Alternar el fondo de las filas.
        for ($indice = 5; $indice <= $ultimaFilaDetalle; $indice++) {
            if ($indice % 2 === 0) {
                $detalle->getStyle("A{$indice}:M{$indice}")
                    ->getFill()
                    ->setFillType(
                        \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID
                    )
                    ->getStartColor()
                    ->setRGB('F1F5F9');
            }
        }

        // El documento se abrirá mostrando el resumen.
        $libro->setActiveSheetIndex(0);

        return $libro;
    }
}
