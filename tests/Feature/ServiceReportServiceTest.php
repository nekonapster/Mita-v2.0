<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Proyecto;
use App\Services\ServiceReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\RegistroHora;

class ServiceReportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_genera_un_informe_de_servicios_sin_actividad(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $servicio = app(ServiceReportService::class);

        $informe = $servicio->obtenerInformeServicios(
            $proyecto,
            '2026-11-01',
            '2026-11-30'
        );

        $this->assertSame(0, $informe['turnos_planificados']);
        $this->assertSame(0, $informe['turnos_prestados']);
        $this->assertSame(0, $informe['plazas_requeridas']);
        $this->assertSame(0, $informe['profesionales']);
        $this->assertSame(0.0, $informe['horas_planificadas']);
        $this->assertSame(0.0, $informe['horas_realizadas']);
        $this->assertSame(0.0, $informe['horas_facturables']);
        $this->assertSame(0.0, $informe['importe_facturable']);
        $this->assertFalse($informe['facturacion_incompleta']);
        $this->assertSame([], $informe['detalle']);
    }
    public function test_no_se_puede_generar_un_informe_con_fechas_invertidas(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $servicio = app(ServiceReportService::class);

        $this->expectException(\InvalidArgumentException::class);

        $this->expectExceptionMessage(
            'La fecha inicial no puede ser posterior a la final.'
        );

        $servicio->obtenerInformeServicios(
            $proyecto,
            '2026-11-30',
            '2026-11-01'
        );
    }
    public function test_contabiliza_solo_turnos_publicados_del_periodo(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $datosTurno = [
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-15',
            'hora_inicio' => '2026-11-15 10:00:00',
            'hora_fin' => '2026-11-15 18:00:00',
            'plazas_necesarias' => 1,
        ];

        foreach (
            [
                \App\Models\Turno::ESTADO_PUBLICADO,
                \App\Models\Turno::ESTADO_BORRADOR,
                \App\Models\Turno::ESTADO_CANCELADO,
            ] as $estado
        ) {
            \App\Models\Turno::create(array_merge(
                $datosTurno,
                ['estado' => $estado]
            ));
        }

        // Turno publicado fuera del período.
        \App\Models\Turno::create(array_merge(
            $datosTurno,
            [
                'fecha' => '2026-12-01',
                'hora_inicio' => '2026-12-01 10:00:00',
                'hora_fin' => '2026-12-01 18:00:00',
                'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
            ]
        ));

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(1, $informe['turnos_planificados']);
    }
    public function test_calcula_plazas_requeridas_y_horas_planificadas(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $datosTurno = [
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-15',
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ];

        \App\Models\Turno::create(array_merge(
            $datosTurno,
            [
                'hora_inicio' => '2026-11-15 08:00:00',
                'hora_fin' => '2026-11-15 16:00:00',
                'plazas_necesarias' => 3,
            ]
        ));

        \App\Models\Turno::create(array_merge(
            $datosTurno,
            [
                'hora_inicio' => '2026-11-15 16:00:00',
                'hora_fin' => '2026-11-15 20:00:00',
                'plazas_necesarias' => 2,
            ]
        ));

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(2, $informe['turnos_planificados']);
        $this->assertSame(5, $informe['plazas_requeridas']);
        $this->assertSame(32.0, $informe['horas_planificadas']);
    }
    public function test_calcula_solo_horas_validadas_de_asignaciones_activas(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $turno = \App\Models\Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-15',
            'hora_inicio' => '2026-11-15 10:00:00',
            'hora_fin' => '2026-11-15 18:00:00',
            'plazas_necesarias' => 3,
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ]);

        $casos = [
            [
                \App\Models\Asignacion::ESTADO_ASIGNADO,
                \App\Models\RegistroHora::ESTADO_VALIDADO,
            ],
            [
                \App\Models\Asignacion::ESTADO_ASIGNADO,
                \App\Models\RegistroHora::ESTADO_PENDIENTE,
            ],
            [
                \App\Models\Asignacion::ESTADO_CANCELADO,
                \App\Models\RegistroHora::ESTADO_VALIDADO,
            ],
        ];

        foreach ($casos as $indice => [$estadoAsignacion, $estadoRegistro]) {
            $empleado = \App\Models\Empleado::create([
                'nombre' => 'Empleado',
                'apellidos' => 'Prueba ' . $indice,
                'dni' => ['12345678Z', '12345679S', '12345680F'][$indice],
                'categoria_id' => $categoria->id,
            ]);

            $asignacion = \App\Models\Asignacion::create([
                'turno_id' => $turno->id,
                'empleado_id' => $empleado->id,
                'estado' => $estadoAsignacion,
            ]);

            \App\Models\RegistroHora::create([
                'asignacion_id' => $asignacion->id,
                'inicio_real' => '2026-11-15 10:00:00',
                'fin_real' => '2026-11-15 18:00:00',
                'descanso_minutos' => 30,
                'horas_computables' => 7.50,
                'estado' => $estadoRegistro,
            ]);
        }

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(24.0, $informe['horas_planificadas']);
        $this->assertSame(7.5, $informe['horas_realizadas']);
        $this->assertSame(1, $informe['turnos_prestados']);
        $this->assertSame(1, $informe['profesionales']);
        $this->assertSame(0.0, $informe['horas_facturables']);
        $this->assertSame(0.0, $informe['importe_facturable']);
        $this->assertTrue($informe['facturacion_incompleta']);
    }
    public function test_un_profesional_con_varios_turnos_se_contabiliza_una_sola_vez(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Empleado',
            'apellidos' => 'Prueba',
            'dni' => '12345678Z',
            'categoria_id' => $categoria->id,
        ]);

        foreach (['2026-11-15', '2026-11-16'] as $fecha) {
            $turno = \App\Models\Turno::create([
                'proyecto_id' => $proyecto->id,
                'instalacion_id' => $instalacion->id,
                'actividad_id' => $actividad->id,
                'categoria_id' => $categoria->id,
                'fecha' => $fecha,
                'hora_inicio' => $fecha . ' 10:00:00',
                'hora_fin' => $fecha . ' 18:00:00',
                'plazas_necesarias' => 1,
                'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
            ]);

            $asignacion = \App\Models\Asignacion::create([
                'turno_id' => $turno->id,
                'empleado_id' => $empleado->id,
                'estado' => \App\Models\Asignacion::ESTADO_ASIGNADO,
            ]);

            \App\Models\RegistroHora::create([
                'asignacion_id' => $asignacion->id,
                'inicio_real' => $fecha . ' 10:00:00',
                'fin_real' => $fecha . ' 18:00:00',
                'descanso_minutos' => 0,
                'horas_computables' => 8,
                'estado' => \App\Models\RegistroHora::ESTADO_VALIDADO,
            ]);
        }

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(2, $informe['turnos_planificados']);
        $this->assertSame(2, $informe['turnos_prestados']);
        $this->assertSame(16.0, $informe['horas_planificadas']);
        $this->assertSame(16.0, $informe['horas_realizadas']);
        $this->assertSame(1, $informe['profesionales']);
    }
    public function test_calcula_facturacion_segun_horas_reales_validadas(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Empleado',
            'apellidos' => 'Prueba',
            'dni' => '12345678Z',
            'categoria_id' => $categoria->id,
        ]);

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        $turno = \App\Models\Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-15',
            'hora_inicio' => '2026-11-15 10:00:00',
            'hora_fin' => '2026-11-15 18:00:00',
            'plazas_necesarias' => 1,
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ]);

        $asignacion = \App\Models\Asignacion::create([
            'turno_id' => $turno->id,
            'empleado_id' => $empleado->id,
            'estado' => \App\Models\Asignacion::ESTADO_ASIGNADO,
        ]);

        \App\Models\RegistroHora::create([
            'asignacion_id' => $asignacion->id,
            'inicio_real' => '2026-11-15 10:00:00',
            'fin_real' => '2026-11-15 18:00:00',
            'descanso_minutos' => 30,
            'horas_computables' => 7.50,
            'estado' => \App\Models\RegistroHora::ESTADO_VALIDADO,
        ]);

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(8.0, $informe['horas_planificadas']);
        $this->assertSame(7.5, $informe['horas_realizadas']);
        $this->assertSame(7.5, $informe['horas_facturables']);
        $this->assertSame(168.75, $informe['importe_facturable']);
        $this->assertFalse($informe['facturacion_incompleta']);

        $this->assertCount(1, $informe['detalle']);

        $detalle = $informe['detalle'][0];

        $this->assertSame($turno->id, $detalle['turno_id']);
        $this->assertSame('2026-11-15', $detalle['fecha']);

        $this->assertSame(
            $instalacion->nombre,
            $detalle['instalacion']
        );

        $this->assertSame(
            $actividad->nombre,
            $detalle['actividad']
        );

        $this->assertSame(
            $categoria->nombre,
            $detalle['categoria']
        );

        $this->assertSame(1, $detalle['plazas_requeridas']);
        $this->assertSame(8.0, $detalle['horas_planificadas']);
        $this->assertSame(7.5, $detalle['horas_realizadas']);
        $this->assertSame(7.5, $detalle['horas_facturables']);
        $this->assertSame(22.50, $detalle['precio_hora']);
        $this->assertSame(168.75, $detalle['importe_facturable']);

        $this->assertSame(
            'horas_reales',
            $detalle['modalidad']
        );

        $this->assertFalse($detalle['facturacion_incompleta']);

        $this->assertCount(1, $detalle['profesionales']);

        $profesional = $detalle['profesionales'][0];

        $this->assertSame(
            $empleado->id,
            $profesional['empleado_id']
        );

        $this->assertSame(
            'Empleado Prueba',
            $profesional['nombre_completo']
        );

        $this->assertSame(
            $asignacion->id,
            $profesional['asignacion_id']
        );

        $this->assertSame(
            30,
            $profesional['descanso_minutos']
        );

        $this->assertSame(
            7.5,
            $profesional['horas_realizadas']
        );

        $this->assertSame(
            'validado',
            $profesional['estado_registro']
        );

        // Simulamos que el registro vuelve a estar pendiente de revisión.
        \App\Models\RegistroHora::where(
            'asignacion_id',
            $asignacion->id
        )->update([
            'estado' => \App\Models\RegistroHora::ESTADO_PENDIENTE,
        ]);

        $informePendiente = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(8.0, $informePendiente['horas_planificadas']);
        $this->assertSame(0.0, $informePendiente['horas_realizadas']);
        $this->assertSame(0.0, $informePendiente['horas_facturables']);
        $this->assertSame(0.0, $informePendiente['importe_facturable']);
        $this->assertTrue($informePendiente['facturacion_incompleta']);

        // Simulamos un turno finalizado sin registro horario.
        \App\Models\RegistroHora::where(
            'asignacion_id',
            $asignacion->id
        )->delete();

        $informeSinRegistro = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(8.0, $informeSinRegistro['horas_planificadas']);
        $this->assertSame(0.0, $informeSinRegistro['horas_realizadas']);
        $this->assertSame(0.0, $informeSinRegistro['horas_facturables']);
        $this->assertSame(0.0, $informeSinRegistro['importe_facturable']);
        $this->assertTrue($informeSinRegistro['facturacion_incompleta']);

        // Verificamos el detalle de un registro pendiente.
        $detallePendiente = $informePendiente['detalle'][0];

        $this->assertTrue(
            $detallePendiente['facturacion_incompleta']
        );

        $this->assertCount(1, $detallePendiente['profesionales']);

        $profesionalPendiente = $detallePendiente['profesionales'][0];

        $this->assertSame(
            RegistroHora::ESTADO_PENDIENTE,
            $profesionalPendiente['estado_registro']
        );

        $this->assertNull($profesionalPendiente['inicio_real']);
        $this->assertNull($profesionalPendiente['fin_real']);
        $this->assertNull($profesionalPendiente['descanso_minutos']);
        $this->assertSame(0.0, $profesionalPendiente['horas_realizadas']);

        // Verificamos el detalle de una asignación sin registro.
        $detalleSinRegistro = $informeSinRegistro['detalle'][0];

        $this->assertTrue(
            $detalleSinRegistro['facturacion_incompleta']
        );

        $this->assertCount(1, $detalleSinRegistro['profesionales']);

        $profesionalSinRegistro = $detalleSinRegistro['profesionales'][0];

        $this->assertNull($profesionalSinRegistro['estado_registro']);
        $this->assertNull($profesionalSinRegistro['inicio_real']);
        $this->assertNull($profesionalSinRegistro['fin_real']);
        $this->assertNull($profesionalSinRegistro['descanso_minutos']);
        $this->assertSame(0.0, $profesionalSinRegistro['horas_realizadas']);
    }
    public function test_calcula_facturacion_segun_horas_planificadas(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Empleado',
            'apellidos' => 'Prueba',
            'dni' => '12345678Z',
            'categoria_id' => $categoria->id,
        ]);

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => \App\Models\TarifaFacturacion::MODALIDAD_HORAS_PLANIFICADAS,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        $turno = \App\Models\Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-15',
            'hora_inicio' => '2026-11-15 10:00:00',
            'hora_fin' => '2026-11-15 18:00:00',
            'plazas_necesarias' => 1,
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ]);

        $asignacion = \App\Models\Asignacion::create([
            'turno_id' => $turno->id,
            'empleado_id' => $empleado->id,
            'estado' => \App\Models\Asignacion::ESTADO_ASIGNADO,
        ]);

        \App\Models\RegistroHora::create([
            'asignacion_id' => $asignacion->id,
            'inicio_real' => '2026-11-15 10:00:00',
            'fin_real' => '2026-11-15 18:00:00',
            'descanso_minutos' => 30,
            'horas_computables' => 7.50,
            'estado' => \App\Models\RegistroHora::ESTADO_VALIDADO,
        ]);

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(8.0, $informe['horas_planificadas']);
        $this->assertSame(7.5, $informe['horas_realizadas']);
        $this->assertSame(8.0, $informe['horas_facturables']);
        $this->assertSame(180.0, $informe['importe_facturable']);
        $this->assertFalse($informe['facturacion_incompleta']);
    }

    public function test_aplica_la_tarifa_vigente_en_la_fecha_de_cada_servicio(): void
    {
        $this->travelTo(
            \Carbon\Carbon::parse(
                '2027-01-01 12:00:00',
                'Europe/Madrid'
            )
        );

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Empleado',
            'apellidos' => 'Prueba',
            'dni' => '12345678Z',
            'categoria_id' => $categoria->id,
        ]);

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-11-30',
        ]);

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 25.00,
            'modalidad' => \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => null,
        ]);

        foreach (['2026-11-15', '2026-12-15'] as $fecha) {
            $turno = \App\Models\Turno::create([
                'proyecto_id' => $proyecto->id,
                'instalacion_id' => $instalacion->id,
                'actividad_id' => $actividad->id,
                'categoria_id' => $categoria->id,
                'fecha' => $fecha,
                'hora_inicio' => $fecha . ' 10:00:00',
                'hora_fin' => $fecha . ' 18:00:00',
                'plazas_necesarias' => 1,
                'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
            ]);

            $asignacion = \App\Models\Asignacion::create([
                'turno_id' => $turno->id,
                'empleado_id' => $empleado->id,
                'estado' => \App\Models\Asignacion::ESTADO_ASIGNADO,
            ]);

            \App\Models\RegistroHora::create([
                'asignacion_id' => $asignacion->id,
                'inicio_real' => $fecha . ' 10:00:00',
                'fin_real' => $fecha . ' 18:00:00',
                'descanso_minutos' => 0,
                'horas_computables' => 8,
                'estado' => \App\Models\RegistroHora::ESTADO_VALIDADO,
            ]);
        }

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-12-31'
            );

        $this->assertSame(2, $informe['turnos_prestados']);
        $this->assertSame(1, $informe['profesionales']);
        $this->assertSame(16.0, $informe['horas_planificadas']);
        $this->assertSame(16.0, $informe['horas_realizadas']);
        $this->assertSame(16.0, $informe['horas_facturables']);
        $this->assertSame(380.0, $informe['importe_facturable']);
        $this->assertFalse($informe['facturacion_incompleta']);
        $this->assertSame(
            'validado',
            $informe['detalle'][0]['estado_servicio']
        );

        $this->assertSame(
            'validado',
            $informe['detalle'][1]['estado_servicio']
        );
    }

    public function test_no_factura_horas_planificadas_de_turnos_sin_cubrir(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => \App\Models\TarifaFacturacion::MODALIDAD_HORAS_PLANIFICADAS,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        \App\Models\Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-15',
            'hora_inicio' => '2026-11-15 10:00:00',
            'hora_fin' => '2026-11-15 18:00:00',
            'plazas_necesarias' => 2,
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ]);

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(1, $informe['turnos_planificados']);
        $this->assertSame(0, $informe['turnos_prestados']);
        $this->assertSame(2, $informe['plazas_requeridas']);
        $this->assertSame(0, $informe['profesionales']);
        $this->assertSame(16.0, $informe['horas_planificadas']);
        $this->assertSame(0.0, $informe['horas_realizadas']);
        $this->assertSame(0.0, $informe['horas_facturables']);
        $this->assertSame(0.0, $informe['importe_facturable']);
        $this->assertTrue($informe['facturacion_incompleta']);
    }

    public function test_filtra_el_informe_de_servicios_por_instalacion(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacionA = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Centro Acuático Cavaleri',
        ]);

        $instalacionB = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Polideportivo Francisco León',
        ]);

        $proyecto->instalaciones()->attach([
            $instalacionA->id,
            $instalacionB->id,
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $datosTurno = [
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-15',
            'hora_inicio' => '2026-11-15 10:00:00',
            'hora_fin' => '2026-11-15 18:00:00',
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ];

        \App\Models\Turno::create(array_merge(
            $datosTurno,
            [
                'instalacion_id' => $instalacionA->id,
                'plazas_necesarias' => 2,
            ]
        ));

        \App\Models\Turno::create(array_merge(
            $datosTurno,
            [
                'instalacion_id' => $instalacionB->id,
                'plazas_necesarias' => 3,
            ]
        ));

        $servicio = app(ServiceReportService::class);

        $informeGlobal = $servicio->obtenerInformeServicios(
            $proyecto,
            '2026-11-01',
            '2026-11-30'
        );

        $informeA = $servicio->obtenerInformeServicios(
            $proyecto,
            '2026-11-01',
            '2026-11-30',
            $instalacionA->id
        );

        $informeB = $servicio->obtenerInformeServicios(
            $proyecto,
            '2026-11-01',
            '2026-11-30',
            $instalacionB->id
        );

        $this->assertSame(2, $informeGlobal['turnos_planificados']);
        $this->assertSame(5, $informeGlobal['plazas_requeridas']);
        $this->assertSame(40.0, $informeGlobal['horas_planificadas']);

        $this->assertSame(1, $informeA['turnos_planificados']);
        $this->assertSame(2, $informeA['plazas_requeridas']);
        $this->assertSame(16.0, $informeA['horas_planificadas']);

        $this->assertSame(1, $informeB['turnos_planificados']);
        $this->assertSame(3, $informeB['plazas_requeridas']);
        $this->assertSame(24.0, $informeB['horas_planificadas']);
    }

    public function test_filtra_el_informe_de_servicios_por_actividad(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $actividadA = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $actividadB = \App\Models\Actividad::create([
            'nombre' => 'Natación',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Monitor deportivo',
            'codigo' => 'MON',
            'activo' => true,
        ]);

        $datosTurno = [
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-15',
            'hora_inicio' => '2026-11-15 10:00:00',
            'hora_fin' => '2026-11-15 18:00:00',
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ];

        \App\Models\Turno::create(array_merge(
            $datosTurno,
            [
                'actividad_id' => $actividadA->id,
                'plazas_necesarias' => 2,
            ]
        ));

        \App\Models\Turno::create(array_merge(
            $datosTurno,
            [
                'actividad_id' => $actividadB->id,
                'plazas_necesarias' => 3,
            ]
        ));

        $servicio = app(ServiceReportService::class);

        $informeGlobal = $servicio->obtenerInformeServicios(
            $proyecto,
            '2026-11-01',
            '2026-11-30'
        );

        $informeA = $servicio->obtenerInformeServicios(
            $proyecto,
            '2026-11-01',
            '2026-11-30',
            null,
            $actividadA->id
        );

        $informeB = $servicio->obtenerInformeServicios(
            $proyecto,
            '2026-11-01',
            '2026-11-30',
            null,
            $actividadB->id
        );

        $this->assertSame(2, $informeGlobal['turnos_planificados']);
        $this->assertSame(5, $informeGlobal['plazas_requeridas']);
        $this->assertSame(40.0, $informeGlobal['horas_planificadas']);

        $this->assertSame(1, $informeA['turnos_planificados']);
        $this->assertSame(2, $informeA['plazas_requeridas']);
        $this->assertSame(16.0, $informeA['horas_planificadas']);

        $this->assertSame(1, $informeB['turnos_planificados']);
        $this->assertSame(3, $informeB['plazas_requeridas']);
        $this->assertSame(24.0, $informeB['horas_planificadas']);

        $otraInstalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Segunda piscina municipal',
        ]);

        $proyecto->instalaciones()->attach($otraInstalacion->id);

        \App\Models\Turno::create(array_merge(
            $datosTurno,
            [
                'instalacion_id' => $otraInstalacion->id,
                'actividad_id' => $actividadA->id,
                'plazas_necesarias' => 4,
            ]
        ));

        // Primera instalación y primera actividad.
        $informeCombinado = $servicio->obtenerInformeServicios(
            $proyecto,
            '2026-11-01',
            '2026-11-30',
            $instalacion->id,
            $actividadA->id
        );

        $this->assertSame(1, $informeCombinado['turnos_planificados']);
        $this->assertSame(2, $informeCombinado['plazas_requeridas']);
        $this->assertSame(16.0, $informeCombinado['horas_planificadas']);
        $this->assertCount(1, $informeCombinado['detalle']);

        // Segunda instalación y actividad inexistente en ella.
        $informeSinCoincidencias = $servicio->obtenerInformeServicios(
            $proyecto,
            '2026-11-01',
            '2026-11-30',
            $otraInstalacion->id,
            $actividadB->id
        );

        $this->assertSame(0, $informeSinCoincidencias['turnos_planificados']);
        $this->assertSame(0, $informeSinCoincidencias['plazas_requeridas']);
        $this->assertSame(0.0, $informeSinCoincidencias['horas_planificadas']);
        $this->assertSame([], $informeSinCoincidencias['detalle']);
    }

    public function test_el_informe_no_incluye_servicios_de_otros_proyectos(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyectoA = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de verano',
            'fecha_inicio' => '2026-01-01',
        ]);

        $proyectoB = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de invierno',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $proyectoA->instalaciones()->attach($instalacion->id);
        $proyectoB->instalaciones()->attach($instalacion->id);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $datosTurno = [
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-15',
            'hora_inicio' => '2026-11-15 10:00:00',
            'hora_fin' => '2026-11-15 18:00:00',
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ];

        $turnoA = \App\Models\Turno::create(array_merge(
            $datosTurno,
            [
                'proyecto_id' => $proyectoA->id,
                'plazas_necesarias' => 2,
            ]
        ));

        $turnoB = \App\Models\Turno::create(array_merge(
            $datosTurno,
            [
                'proyecto_id' => $proyectoB->id,
                'plazas_necesarias' => 5,
            ]
        ));

        $servicio = app(ServiceReportService::class);

        $informeA = $servicio->obtenerInformeServicios(
            $proyectoA,
            '2026-11-01',
            '2026-11-30',
            $instalacion->id,
            $actividad->id
        );

        $informeB = $servicio->obtenerInformeServicios(
            $proyectoB,
            '2026-11-01',
            '2026-11-30',
            $instalacion->id,
            $actividad->id
        );

        $this->assertSame(1, $informeA['turnos_planificados']);
        $this->assertSame(2, $informeA['plazas_requeridas']);
        $this->assertSame(16.0, $informeA['horas_planificadas']);
        $this->assertCount(1, $informeA['detalle']);
        $this->assertSame(
            $turnoA->id,
            $informeA['detalle'][0]['turno_id']
        );

        $this->assertSame(1, $informeB['turnos_planificados']);
        $this->assertSame(5, $informeB['plazas_requeridas']);
        $this->assertSame(40.0, $informeB['horas_planificadas']);
        $this->assertCount(1, $informeB['detalle']);
        $this->assertSame(
            $turnoB->id,
            $informeB['detalle'][0]['turno_id']
        );
    }

    public function test_el_importe_total_coincide_con_la_suma_del_detalle(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Empleado',
            'apellidos' => 'Prueba',
            'dni' => '12345678Z',
            'categoria_id' => $categoria->id,
        ]);

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        foreach (['2026-11-15', '2026-11-16', '2026-11-17'] as $fecha) {

            $turno = \App\Models\Turno::create([
                'proyecto_id' => $proyecto->id,
                'instalacion_id' => $instalacion->id,
                'actividad_id' => $actividad->id,
                'categoria_id' => $categoria->id,
                'fecha' => $fecha,
                'hora_inicio' => $fecha . ' 10:00:00',
                'hora_fin' => $fecha . ' 11:15:00',
                'plazas_necesarias' => 1,
                'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
            ]);

            $asignacion = \App\Models\Asignacion::create([
                'turno_id' => $turno->id,
                'empleado_id' => $empleado->id,
                'estado' => \App\Models\Asignacion::ESTADO_CONFIRMADO,
            ]);

            RegistroHora::create([
                'asignacion_id' => $asignacion->id,
                'inicio_real' => $fecha . ' 10:00:00',
                'fin_real' => $fecha . ' 11:15:00',
                'descanso_minutos' => 0,
                'horas_computables' => 1.25,
                'estado' => RegistroHora::ESTADO_VALIDADO,
            ]);
        }

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertCount(3, $informe['detalle']);
        $this->assertSame(3.75, $informe['horas_facturables']);

        foreach ($informe['detalle'] as $detalle) {
            $this->assertSame(28.13, $detalle['importe_facturable']);
        }

        $sumaDetalle = round(
            array_sum(array_column(
                $informe['detalle'],
                'importe_facturable'
            )),
            2
        );

        $this->assertSame(84.39, $sumaDetalle);

        $this->assertSame(
            $sumaDetalle,
            $informe['importe_facturable']
        );
        // Comprobamos que las tarifas se cargan mediante una única consulta.
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();

        try {
            app(ServiceReportService::class)
                ->obtenerInformeServicios(
                    $proyecto,
                    '2026-11-01',
                    '2026-11-30'
                );

            $consultasTarifas = collect(
                \Illuminate\Support\Facades\DB::getQueryLog()
            )->filter(
                fn($consulta) => str_contains(
                    strtolower($consulta['query']),
                    'tarifas_facturacion'
                )
            )->count();
        } finally {
            \Illuminate\Support\Facades\DB::disableQueryLog();
            \Illuminate\Support\Facades\DB::flushQueryLog();
        }

        $this->assertSame(
            1,
            $consultasTarifas,
            'Las tarifas deben cargarse mediante una única consulta.'
        );
    }

    public function test_un_servicio_sin_cobertura_no_puede_tener_facturacion_completa(): void
    {
        $this->travelTo(
            \Carbon\Carbon::parse(
                '2026-12-03 12:00:00',
                'Europe/Madrid'
            )
        );

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $proyecto->instalaciones()->attach($instalacion->id);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        \App\Models\Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-25',
            'hora_inicio' => '2026-11-25 10:00:00',
            'hora_fin' => '2026-11-25 18:00:00',
            'plazas_necesarias' => 1,
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ]);

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 24.00,
            'modalidad' =>
            \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(1, $informe['turnos_planificados']);
        $this->assertSame(0, $informe['turnos_prestados']);
        $this->assertSame(8.0, $informe['horas_planificadas']);
        $this->assertSame(0.0, $informe['horas_realizadas']);
        $this->assertSame(0.0, $informe['horas_facturables']);
        $this->assertSame(0.0, $informe['importe_facturable']);

        $this->assertEmpty(
            $informe['detalle'][0]['profesionales']
        );

        $this->assertTrue(
            $informe['detalle'][0]['facturacion_incompleta']
        );

        $this->assertTrue(
            $informe['resumen'][0]['facturacion_incompleta']
        );

        $this->assertTrue(
            $informe['facturacion_incompleta']
        );

        $this->assertSame(
            'sin_cobertura',
            $informe['detalle'][0]['estado_servicio']
        );
    }

    public function test_un_servicio_con_cobertura_parcial_factura_solo_las_horas_validadas(): void
    {
        $this->travelTo(
            \Carbon\Carbon::parse(
                '2026-12-03 12:00:00',
                'Europe/Madrid'
            )
        );

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $proyecto->instalaciones()->attach($instalacion->id);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $turno = \App\Models\Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-25',
            'hora_inicio' => '2026-11-25 10:00:00',
            'hora_fin' => '2026-11-25 18:00:00',
            'plazas_necesarias' => 3,
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ]);

        foreach (['12345678Z', '87654321X'] as $indice => $dni) {
            $empleado = \App\Models\Empleado::create([
                'nombre' => 'Empleado ' . ($indice + 1),
                'apellidos' => 'Prueba',
                'dni' => $dni,
                'categoria_id' => $categoria->id,
            ]);

            $asignacion = \App\Models\Asignacion::create([
                'turno_id' => $turno->id,
                'empleado_id' => $empleado->id,
                'estado' => \App\Models\Asignacion::ESTADO_ASIGNADO,
            ]);

            \App\Models\RegistroHora::create([
                'asignacion_id' => $asignacion->id,
                'inicio_real' => '2026-11-25 10:00:00',
                'fin_real' => '2026-11-25 18:00:00',
                'descanso_minutos' => 0,
                'horas_computables' => 8,
                'estado' => \App\Models\RegistroHora::ESTADO_VALIDADO,
            ]);
        }

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 24.00,
            'modalidad' =>
            \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(1, $informe['turnos_planificados']);
        $this->assertSame(1, $informe['turnos_prestados']);
        $this->assertSame(3, $informe['plazas_requeridas']);
        $this->assertSame(2, $informe['profesionales']);

        $this->assertSame(24.0, $informe['horas_planificadas']);
        $this->assertSame(16.0, $informe['horas_realizadas']);
        $this->assertSame(16.0, $informe['horas_facturables']);
        $this->assertSame(384.0, $informe['importe_facturable']);

        $this->assertCount(
            2,
            $informe['detalle'][0]['profesionales']
        );

        $this->assertTrue(
            $informe['detalle'][0]['facturacion_incompleta']
        );

        $this->assertTrue(
            $informe['resumen'][0]['facturacion_incompleta']
        );

        $this->assertTrue(
            $informe['facturacion_incompleta']
        );

        $this->assertSame(
            'cobertura_parcial',
            $informe['detalle'][0]['estado_servicio']
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modalidadesFacturacion')]
    public function test_no_factura_servicios_futuros_aunque_tengan_registros_validados(
        string $modalidad,
        string $fechaReferencia
    ): void {
        $this->travelTo(
            \Carbon\Carbon::parse(
                $fechaReferencia,
                'Europe/Madrid'
            )
        );

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $proyecto->instalaciones()->attach($instalacion->id);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Empleado',
            'apellidos' => 'Prueba',
            'dni' => '12345678Z',
            'categoria_id' => $categoria->id,
        ]);

        $turno = \App\Models\Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-12-04',
            'hora_inicio' => '2026-12-04 10:00:00',
            'hora_fin' => '2026-12-04 18:00:00',
            'plazas_necesarias' => 1,
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ]);

        $asignacion = \App\Models\Asignacion::create([
            'turno_id' => $turno->id,
            'empleado_id' => $empleado->id,
            'estado' => \App\Models\Asignacion::ESTADO_ASIGNADO,
        ]);

        \App\Models\RegistroHora::create([
            'asignacion_id' => $asignacion->id,
            'inicio_real' => '2026-12-04 10:00:00',
            'fin_real' => '2026-12-04 18:00:00',
            'descanso_minutos' => 0,
            'horas_computables' => 8,
            'estado' => \App\Models\RegistroHora::ESTADO_VALIDADO,
        ]);

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 24.00,
            'modalidad' => $modalidad,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-12-01',
                '2026-12-31'
            );

        $this->assertSame(1, $informe['turnos_planificados']);
        $this->assertSame(8.0, $informe['horas_planificadas']);

        $this->assertSame(0, $informe['turnos_prestados']);
        $this->assertSame(0, $informe['profesionales']);
        $this->assertSame(0.0, $informe['horas_realizadas']);
        $this->assertSame(0.0, $informe['horas_facturables']);
        $this->assertSame(0.0, $informe['importe_facturable']);

        $this->assertSame(
            0.0,
            $informe['detalle'][0]['horas_realizadas']
        );

        $this->assertSame(
            0.0,
            $informe['detalle'][0]['profesionales'][0]['horas_realizadas']
        );

        $this->assertTrue(
            $informe['detalle'][0]['facturacion_incompleta']
        );

        $this->assertTrue(
            $informe['facturacion_incompleta']
        );

        $this->assertSame(
            $fechaReferencia === '2026-12-03 12:00:00'
                ? 'programado'
                : 'en_curso',
            $informe['detalle'][0]['estado_servicio']
        );
    }


    public static function modalidadesFacturacion(): array
    {
        return [
            'horas reales - servicio futuro' => [
                \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
                '2026-12-03 12:00:00',
            ],
            'horas planificadas - servicio futuro' => [
                \App\Models\TarifaFacturacion::MODALIDAD_HORAS_PLANIFICADAS,
                '2026-12-03 12:00:00',
            ],
            'horas reales - servicio en curso' => [
                \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
                '2026-12-04 12:00:00',
            ],
            'horas planificadas - servicio en curso' => [
                \App\Models\TarifaFacturacion::MODALIDAD_HORAS_PLANIFICADAS,
                '2026-12-04 12:00:00',
            ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('estadosOperativosPendientes')]
    public function test_identifica_estados_operativos_pendientes(
        ?string $estadoRegistro,
        string $estadoEsperado,
        string $finReal
    ): void {
        $this->travelTo(
            \Carbon\Carbon::parse(
                '2026-12-03 12:00:00',
                'Europe/Madrid'
            )
        );

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $proyecto->instalaciones()->attach($instalacion->id);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
            'activo' => true,
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Empleado',
            'apellidos' => 'Prueba',
            'dni' => '12345678Z',
            'categoria_id' => $categoria->id,
        ]);

        $turno = \App\Models\Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-11-25',
            'hora_inicio' => '2026-11-25 10:00:00',
            'hora_fin' => '2026-11-25 18:00:00',
            'plazas_necesarias' => 1,
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ]);

        $asignacion = \App\Models\Asignacion::create([
            'turno_id' => $turno->id,
            'empleado_id' => $empleado->id,
            'estado' => \App\Models\Asignacion::ESTADO_ASIGNADO,
        ]);

        if ($estadoRegistro !== null) {
            \App\Models\RegistroHora::create([
                'asignacion_id' => $asignacion->id,
                'inicio_real' => '2026-11-25 10:00:00',
                'fin_real' => $finReal,
                'descanso_minutos' => 0,
                'horas_computables' => 8,
                'estado' => $estadoRegistro,
            ]);
        }

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 24.00,
            'modalidad' =>
            \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        $informe = app(ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-11-01',
                '2026-11-30'
            );

        $this->assertSame(
            $estadoEsperado,
            $informe['detalle'][0]['estado_servicio']
        );

        $this->assertSame(0, $informe['turnos_prestados']);
        $this->assertSame(0, $informe['profesionales']);
        $this->assertSame(0.0, $informe['horas_realizadas']);
        $this->assertSame(0.0, $informe['horas_facturables']);
        $this->assertSame(0.0, $informe['importe_facturable']);

        $this->assertTrue(
            $informe['detalle'][0]['facturacion_incompleta']
        );

        $this->assertTrue(
            $informe['resumen'][0]['facturacion_incompleta']
        );

        $this->assertTrue(
            $informe['facturacion_incompleta']
        );
    }

    public static function estadosOperativosPendientes(): array
    {
        return [
            'pendiente de registro' => [
                null,
                'pendiente_registro',
                '2026-11-25 18:00:00',
            ],

            'pendiente de validacion' => [
                \App\Models\RegistroHora::ESTADO_PENDIENTE,
                'pendiente_validacion',
                '2026-11-25 18:00:00',
            ],

            'registro inconsistente' => [
                \App\Models\RegistroHora::ESTADO_VALIDADO,
                'registro_inconsistente',
                '2026-12-04 18:00:00',
            ],
        ];
    }
}
