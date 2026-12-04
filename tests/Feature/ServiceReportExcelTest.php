<?php

namespace Tests\Feature;

use App\Services\ServiceReportExcelService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ServiceReportExcelTest extends TestCase
{
    public function test_el_libro_excel_contiene_las_dos_hojas_del_informe(): void
    {
        $informe = [
            'turnos_planificados' => 0,
            'turnos_prestados' => 0,
            'plazas_requeridas' => 0,
            'profesionales' => 0,
            'horas_planificadas' => 0.00,
            'horas_realizadas' => 0.00,
            'horas_facturables' => 0.00,
            'importe_facturable' => 0.00,
            'facturacion_incompleta' => false,
            'resumen' => [],
            'detalle' => [],
        ];

        $libro = app(ServiceReportExcelService::class)
            ->generarLibro(
                $informe,
                'Ayuntamiento de Pruebas',
                'Contrato de pruebas',
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertInstanceOf(Spreadsheet::class, $libro);

        $this->assertSame(2, $libro->getSheetCount());

        $this->assertSame(
            ['Resumen', 'Detalle de servicios'],
            $libro->getSheetNames()
        );

        $this->assertSame(
            'Informe de servicios prestados',
            $libro->getSheetByName('Resumen')->getCell('A1')->getValue()
        );

        $this->assertSame(
            'DOCUMENTO PROVISIONAL',
            $libro->getSheetByName('Resumen')->getCell('A2')->getValue()
        );

        $libro->disconnectWorksheets();
    }

    public function test_el_excel_contiene_los_datos_generales_y_los_indicadores(): void
    {
        $informe = [
            'turnos_planificados' => 12,
            'turnos_prestados' => 10,
            'plazas_requeridas' => 12,
            'profesionales' => 4,
            'horas_planificadas' => 78.00,
            'horas_realizadas' => 77.75,
            'horas_facturables' => 77.75,
            'importe_facturable' => 1716.00,
            'facturacion_incompleta' => true,
            'resumen' => [],
            'detalle' => [],
        ];

        $libro = app(ServiceReportExcelService::class)
            ->generarLibro(
                $informe,
                'Ayuntamiento de Pruebas',
                'Contrato de pruebas',
                '2026-11-01',
                '2026-11-30'
            );

        $hoja = $libro->getSheetByName('Resumen');

        $this->assertSame(
            'Ayuntamiento de Pruebas',
            $hoja->getCell('B4')->getValue()
        );

        $this->assertSame(
            'Contrato de pruebas',
            $hoja->getCell('B5')->getValue()
        );

        $this->assertSame(
            '01/11/2026 - 30/11/2026',
            $hoja->getCell('B6')->getValue()
        );

        $this->assertSame(
            'Facturación incompleta',
            $hoja->getCell('B7')->getValue()
        );

        $indicadores = [
            'B10' => 12,
            'B11' => 10,
            'B12' => 12,
            'B13' => 4,
            'B14' => 78.00,
            'B15' => 77.75,
            'B16' => 77.75,
            'B17' => 1716.00,
        ];

        foreach ($indicadores as $celda => $valor) {
            $this->assertEquals(
                $valor,
                $hoja->getCell($celda)->getValue()
            );

            $this->assertSame(
                'n',
                $hoja->getCell($celda)->getDataType()
            );
        }

        $libro->disconnectWorksheets();
    }

    public function test_el_excel_contiene_el_resumen_agrupado_y_los_totales(): void
    {
        $informe = [
            'turnos_planificados' => 12,
            'turnos_prestados' => 12,
            'plazas_requeridas' => 12,
            'profesionales' => 4,
            'horas_planificadas' => 78.00,
            'horas_realizadas' => 77.75,
            'horas_facturables' => 77.75,
            'importe_facturable' => 1716.00,
            'facturacion_incompleta' => false,

            'resumen' => [
                [
                    'instalacion_id' => 1,
                    'actividad_id' => 1,
                    'instalacion' => 'Centro Acuático Cavaleri',
                    'actividad' => 'Socorrismo',
                    'turnos_planificados' => 6,
                    'plazas_requeridas' => 6,
                    'horas_planificadas' => 48.00,
                    'horas_realizadas' => 47.75,
                    'horas_facturables' => 47.75,
                    'importe_facturable' => 1146.00,
                    'facturacion_incompleta' => false,
                ],
                [
                    'instalacion_id' => 2,
                    'actividad_id' => 2,
                    'instalacion' => 'Polideportivo Fco. Leon',
                    'actividad' => 'Administración',
                    'turnos_planificados' => 6,
                    'plazas_requeridas' => 6,
                    'horas_planificadas' => 30.00,
                    'horas_realizadas' => 30.00,
                    'horas_facturables' => 30.00,
                    'importe_facturable' => 570.00,
                    'facturacion_incompleta' => false,
                ],
            ],

            'detalle' => [],
        ];

        $libro = app(ServiceReportExcelService::class)
            ->generarLibro(
                $informe,
                'Ayuntamiento de Pruebas',
                'Contrato de pruebas',
                '2026-11-01',
                '2026-11-30'
            );

        $hoja = $libro->getSheetByName('Resumen');

        $this->assertSame(
            'Resumen por instalación y actividad',
            $hoja->getCell('A19')->getValue()
        );

        $this->assertSame(
            'Instalación',
            $hoja->getCell('A20')->getValue()
        );

        $this->assertSame(
            'Centro Acuático Cavaleri',
            $hoja->getCell('A21')->getValue()
        );

        $this->assertSame(
            'Socorrismo',
            $hoja->getCell('B21')->getValue()
        );

        $this->assertEquals(
            47.75,
            $hoja->getCell('G21')->getValue()
        );

        $this->assertEquals(
            1146.00,
            $hoja->getCell('H21')->getValue()
        );

        $this->assertSame(
            'Polideportivo Fco. Leon',
            $hoja->getCell('A22')->getValue()
        );

        $this->assertEquals(
            570.00,
            $hoja->getCell('H22')->getValue()
        );

        $this->assertSame(
            'TOTAL',
            $hoja->getCell('A23')->getValue()
        );

        $totales = [
            'C23' => 12,
            'D23' => 12,
            'E23' => 78.00,
            'F23' => 77.75,
            'G23' => 77.75,
            'H23' => 1716.00,
        ];

        foreach ($totales as $celda => $valor) {
            $this->assertEquals(
                $valor,
                $hoja->getCell($celda)->getValue()
            );

            $this->assertSame(
                'n',
                $hoja->getCell($celda)->getDataType()
            );
        }

        $libro->disconnectWorksheets();
    }

    public function test_el_excel_contiene_el_detalle_completo_de_servicios(): void
    {
        $informe = [
            'turnos_planificados' => 2,
            'turnos_prestados' => 1,
            'plazas_requeridas' => 2,
            'profesionales' => 1,
            'horas_planificadas' => 13.00,
            'horas_realizadas' => 7.75,
            'horas_facturables' => 7.75,
            'importe_facturable' => 186.00,
            'facturacion_incompleta' => true,
            'resumen' => [],

            'detalle' => [
                [
                    'turno_id' => 1,
                    'fecha' => '2026-11-23',
                    'instalacion' => 'Centro Acuático Cavaleri',
                    'actividad' => 'Socorrismo',
                    'categoria' => 'Socorrista',
                    'plazas_requeridas' => 1,
                    'horas_planificadas' => 8.00,
                    'horas_realizadas' => 7.75,
                    'horas_facturables' => 7.75,
                    'precio_hora' => 24.00,
                    'importe_facturable' => 186.00,
                    'modalidad' => 'horas_reales',
                    'estado_servicio' => 'validado',
                    'facturacion_incompleta' => false,
                    'profesionales' => [],
                ],
                [
                    'turno_id' => 2,
                    'fecha' => '2026-11-24',
                    'instalacion' => 'Polideportivo Fco. Leon',
                    'actividad' => 'Administración',
                    'categoria' => 'Administrativo',
                    'plazas_requeridas' => 1,
                    'horas_planificadas' => 5.00,
                    'horas_realizadas' => 0.00,
                    'horas_facturables' => 0.00,
                    'precio_hora' => null,
                    'importe_facturable' => 0.00,
                    'modalidad' => null,
                    'estado_servicio' => 'sin_cobertura',
                    'facturacion_incompleta' => true,
                    'profesionales' => [],
                ],
            ],
        ];

        $libro = app(ServiceReportExcelService::class)
            ->generarLibro(
                $informe,
                'Ayuntamiento de Pruebas',
                'Contrato de pruebas',
                '2026-11-01',
                '2026-11-30'
            );

        $hoja = $libro->getSheetByName('Detalle de servicios');

        $this->assertSame(
            'Detalle de servicios',
            $hoja->getCell('A1')->getValue()
        );

        $this->assertSame(
            'DOCUMENTO PROVISIONAL',
            $hoja->getCell('A2')->getValue()
        );

        $encabezados = [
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
        ];

        $this->assertSame(
            $encabezados,
            $hoja->rangeToArray('A4:M4')[0]
        );

        $this->assertEquals(
            \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(
                new \DateTimeImmutable('2026-11-23')
            ),
            $hoja->getCell('A5')->getValue()
        );

        $this->assertSame(
            'dd/mm/yyyy',
            $hoja->getStyle('A5')
                ->getNumberFormat()
                ->getFormatCode()
        );

        $textos = [
            'B5' => 'Centro Acuático Cavaleri',
            'C5' => 'Socorrismo',
            'D5' => 'Socorrista',
            'J5' => 'Horas reales validadas',
            'L5' => 'Validado',
            'M5' => 'Facturación completa',
            'B6' => 'Polideportivo Fco. Leon',
            'C6' => 'Administración',
            'D6' => 'Administrativo',
            'J6' => 'Sin definir',
            'L6' => 'Sin cobertura',
            'M6' => 'Facturación incompleta',
        ];

        foreach ($textos as $celda => $valor) {
            $this->assertSame(
                $valor,
                $hoja->getCell($celda)->getValue()
            );

            $this->assertSame(
                's',
                $hoja->getCell($celda)->getDataType()
            );
        }

        $numericos = [
            'E5' => 1,
            'F5' => 8.00,
            'G5' => 7.75,
            'H5' => 7.75,
            'I5' => 24.00,
            'K5' => 186.00,
            'E6' => 1,
            'F6' => 5.00,
            'G6' => 0.00,
            'H6' => 0.00,
            'K6' => 0.00,
        ];

        foreach ($numericos as $celda => $valor) {
            $this->assertEquals(
                $valor,
                $hoja->getCell($celda)->getValue()
            );

            $this->assertSame(
                'n',
                $hoja->getCell($celda)->getDataType()
            );
        }

        $this->assertNull(
            $hoja->getCell('I6')->getValue()
        );

        $this->assertSame(6, $hoja->getHighestDataRow());

        $libro->disconnectWorksheets();
    }

    public function test_el_excel_no_interpreta_los_textos_como_formulas(): void
    {
        $texto = '=1+1';

        $informe = [
            'turnos_planificados' => 1,
            'turnos_prestados' => 1,
            'plazas_requeridas' => 1,
            'profesionales' => 1,
            'horas_planificadas' => 8.00,
            'horas_realizadas' => 8.00,
            'horas_facturables' => 8.00,
            'importe_facturable' => 192.00,
            'facturacion_incompleta' => false,

            'resumen' => [
                [
                    'instalacion_id' => 1,
                    'actividad_id' => 1,
                    'instalacion' => $texto,
                    'actividad' => $texto,
                    'turnos_planificados' => 1,
                    'plazas_requeridas' => 1,
                    'horas_planificadas' => 8.00,
                    'horas_realizadas' => 8.00,
                    'horas_facturables' => 8.00,
                    'importe_facturable' => 192.00,
                    'facturacion_incompleta' => false,
                ],
            ],

            'detalle' => [
                [
                    'turno_id' => 1,
                    'fecha' => '2026-11-23',
                    'instalacion' => $texto,
                    'actividad' => $texto,
                    'categoria' => $texto,
                    'plazas_requeridas' => 1,
                    'horas_planificadas' => 8.00,
                    'horas_realizadas' => 8.00,
                    'horas_facturables' => 8.00,
                    'precio_hora' => 24.00,
                    'importe_facturable' => 192.00,
                    'modalidad' => 'horas_reales',
                    'estado_servicio' => 'validado',
                    'facturacion_incompleta' => false,
                    'profesionales' => [],
                ],
            ],
        ];

        $libro = app(ServiceReportExcelService::class)
            ->generarLibro(
                $informe,
                $texto,
                $texto,
                '2026-11-01',
                '2026-11-30'
            );

        $celdas = [
            'Resumen' => ['B4', 'B5', 'A21', 'B21'],
            'Detalle de servicios' => ['B5', 'C5', 'D5'],
        ];

        foreach ($celdas as $nombreHoja => $referencias) {
            $hoja = $libro->getSheetByName($nombreHoja);

            foreach ($referencias as $referencia) {
                $celda = $hoja->getCell($referencia);

                $this->assertSame(
                    $texto,
                    $celda->getValue()
                );

                $this->assertSame(
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING,
                    $celda->getDataType()
                );

                $this->assertFalse(
                    $celda->isFormula()
                );
            }
        }

        $libro->disconnectWorksheets();
    }

    public function test_el_excel_contiene_formato_profesional_y_controles_de_navegacion(): void
    {
        $informe = [
            'turnos_planificados' => 0,
            'turnos_prestados' => 0,
            'plazas_requeridas' => 0,
            'profesionales' => 0,
            'horas_planificadas' => 0.00,
            'horas_realizadas' => 0.00,
            'horas_facturables' => 0.00,
            'importe_facturable' => 0.00,
            'facturacion_incompleta' => false,
            'resumen' => [],
            'detalle' => [],
        ];

        $libro = app(ServiceReportExcelService::class)
            ->generarLibro(
                $informe,
                'Ayuntamiento de Pruebas',
                'Contrato de pruebas',
                '2026-11-01',
                '2026-11-30'
            );

        // Comprobar la hoja activa antes de consultar los estilos.
        $this->assertSame(
            'Resumen',
            $libro->getActiveSheet()->getTitle()
        );

        $resumen = $libro->getSheetByName('Resumen');
        $detalle = $libro->getSheetByName('Detalle de servicios');

        // Encabezados destacados.
        $this->assertTrue(
            $resumen->getStyle('A1')->getFont()->getBold()
        );

        $this->assertTrue(
            $resumen->getStyle('A20')->getFont()->getBold()
        );

        $this->assertTrue(
            $detalle->getStyle('A4')->getFont()->getBold()
        );

        // Color corporativo de los encabezados.
        $this->assertSame(
            '334155',
            $resumen->getStyle('A20')
                ->getFill()
                ->getStartColor()
                ->getRGB()
        );

        $this->assertSame(
            '334155',
            $detalle->getStyle('A4')
                ->getFill()
                ->getStartColor()
                ->getRGB()
        );

        // Inmovilizar encabezados durante el desplazamiento.
        $this->assertSame(
            'A5',
            $detalle->getFreezePane()
        );

        // Filtros nativos de Excel.
        $this->assertSame(
            'A4:M4',
            $detalle->getAutoFilter()->getRange()
        );

        // Ocultar las líneas de cuadrícula.
        $this->assertFalse(
            $resumen->getShowGridlines()
        );

        $this->assertFalse(
            $detalle->getShowGridlines()
        );

        // Anchura suficiente para los datos contractuales.
        $this->assertGreaterThanOrEqual(
            32,
            $resumen->getColumnDimension('A')->getWidth()
        );

        $this->assertGreaterThanOrEqual(
            32,
            $detalle->getColumnDimension('B')->getWidth()
        );

        $libro->disconnectWorksheets();
    }
}
