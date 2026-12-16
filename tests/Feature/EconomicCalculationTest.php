<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Asignacion;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Contrato;
use App\Models\Empleado;
use App\Models\Instalacion;
use App\Models\MovimientoEconomico;
use App\Models\Proyecto;
use App\Models\RegistroHora;
use App\Models\TarifaCoste;
use App\Models\Turno;
use App\Services\EconomicCalculationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EconomicCalculationTest extends TestCase
{
    use RefreshDatabase;

    private Proyecto $proyecto;
    private Empleado $empleado;
    private Turno $turno;
    private EconomicCalculationService $econService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->econService = new EconomicCalculationService();

        $cat = Categoria::create(['nombre' => 'Socorrista', 'codigo' => 'SOC']);
        $this->empleado = Empleado::create([
            'nombre' => 'Carlos',
            'apellidos' => 'García',
            'categoria_id' => $cat->id,
            'activo' => true,
        ]);

        Contrato::create([
            'empleado_id' => $this->empleado->id,
            'tipo_contrato' => 'Indefinido',
            'fecha_inicio' => '2026-01-01',
            'jornada_semanal_horas' => 40.00,
        ]);

        // Tarifa por hora de 15.00 €
        TarifaCoste::create([
            'empleado_id' => $this->empleado->id,
            'coste_hora' => 15.00,
            'fecha_inicio' => '2026-01-01',
        ]);

        $cliente = Cliente::create(['razon_social' => 'Ayuntamiento']);
        $inst = Instalacion::create(['cliente_id' => $cliente->id, 'nombre' => 'Piscina Municipal']);
        $act = Actividad::create(['nombre' => 'Socorrismo']);

        $this->proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Campaña 2026',
            'fecha_inicio' => '2026-06-01',
        ]);

        // Turno de 8 horas: 10:00 a 18:00
        $this->turno = Turno::create([
            'proyecto_id' => $this->proyecto->id,
            'instalacion_id' => $inst->id,
            'actividad_id' => $act->id,
            'categoria_id' => $cat->id,
            'fecha' => '2026-06-10',
            'hora_inicio' => Carbon::parse('2026-06-10 10:00:00', 'Europe/Madrid'),
            'hora_fin' => Carbon::parse('2026-06-10 18:00:00', 'Europe/Madrid'),
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);

        $asig = Asignacion::create([
            'turno_id' => $this->turno->id,
            'empleado_id' => $this->empleado->id,
            'estado' => Asignacion::ESTADO_CONFIRMADO,
        ]);

        // Registro de horas validadas: 7.50 horas computables
        RegistroHora::create([
            'asignacion_id' => $asig->id,
            'inicio_real' => Carbon::parse('2026-06-10 10:00:00', 'Europe/Madrid'),
            'fin_real' => Carbon::parse('2026-06-10 18:00:00', 'Europe/Madrid'),
            'descanso_minutos' => 30,
            'horas_computables' => 7.50,
            'estado' => RegistroHora::ESTADO_VALIDADO,
        ]);

        // Movimientos económicos: 1000 € ingreso, 100 € gasto en materiales
        MovimientoEconomico::create([
            'proyecto_id' => $this->proyecto->id,
            'tipo' => MovimientoEconomico::TIPO_INGRESO,
            'fecha' => '2026-06-10',
            'concepto' => 'Factura cliente',
            'importe' => 1000.00,
        ]);

        MovimientoEconomico::create([
            'proyecto_id' => $this->proyecto->id,
            'tipo' => MovimientoEconomico::TIPO_GASTO,
            'fecha' => '2026-06-10',
            'concepto' => 'Material botiquín',
            'importe' => 100.00,
        ]);
    }

    public function test_calculates_projected_and_actual_costs_accurately(): void
    {
        $informe = $this->econService->calcularInformeProyecto($this->proyecto);

        // Turno de 8 horas x 15 €/h = 120.00 €
        $this->assertEquals(8.00, $informe['horas_previstas']);
        $this->assertEquals(120.00, $informe['coste_personal_previsto']);
        $this->assertFalse($informe['coste_previsto_incompleto']);

        // Horas reales validadas: 7.50h x 15 €/h = 112.50 €
        $this->assertEquals(7.50, $informe['horas_realizadas']);
        $this->assertEquals(112.50, $informe['coste_personal_real']);
        $this->assertFalse($informe['coste_real_incompleto']);

        // Ingresos: 1000 €, Gastos adicionales: 100 €
        $this->assertEquals(1000.00, $informe['ingresos_totales']);
        $this->assertEquals(100.00, $informe['gastos_adicionales']);

        // Resultado estimado = 1000 - 112.50 - 100 = 787.50 €
        $this->assertEquals(787.50, $informe['resultado_estimado']);
        $this->assertNotEmpty($informe['desglose_explicativo']);
    }

    public function test_flags_incomplete_cost_when_rate_is_missing(): void
    {
        // Borramos la tarifa
        TarifaCoste::query()->delete();

        $informe = $this->econService->calcularInformeProyecto($this->proyecto);

        $this->assertTrue($informe['coste_previsto_incompleto']);
        $this->assertTrue($informe['coste_real_incompleto']);
        $this->assertEquals(0.00, $informe['coste_personal_real']);
    }

    public function test_cancelled_assignment_does_not_count_hours(): void
    {
        // Crear una segunda empleada
        $ana = Empleado::create([
            'nombre' => 'Ana',
            'apellidos' => 'Prueba',
            'categoria_id' => $this->empleado->categoria_id,
            'activo' => true,
        ]);

        // Asignación cancelada, conservada como historial
        $asignacion = Asignacion::create([
            'turno_id' => $this->turno->id,
            'empleado_id' => $ana->id,
            'estado' => Asignacion::ESTADO_CANCELADO,
        ]);

        $informe = $this->econService
            ->calcularInformeProyecto($this->proyecto);

        // La asignación cancelada sigue existiendo
        $this->assertDatabaseHas('asignaciones', [
            'id' => $asignacion->id,
            'estado' => Asignacion::ESTADO_CANCELADO,
        ]);

        // Solo computan las horas de Carlos
        $this->assertEquals(8, $informe['horas_previstas']);
        $this->assertEquals(7.5, $informe['horas_realizadas']);

        // Los costes tampoco deben incrementarse
        $this->assertEquals(120, $informe['coste_personal_previsto']);
        $this->assertEquals(112.50, $informe['coste_personal_real']);
    }

    public function test_employee_hours_summary_calculates_individual_hours(): void
    {
        $servicio = new \App\Services\EmployeeHoursSummaryService();

        $resumen = $servicio->calcular(
            $this->empleado,
            '2026-06-01',
            '2026-06-30'
        );

        // Carlos tiene 8 horas planificadas
        $this->assertEquals(
            8,
            $resumen['horas_planificadas']
        );

        // Carlos ha trabajado 7,5 horas validadas
        $this->assertEquals(
            7.5,
            $resumen['horas_realizadas']
        );

        // No tiene horas pendientes
        $this->assertEquals(
            0,
            $resumen['horas_pendientes']
        );

        // No tiene horas canceladas
        $this->assertEquals(
            0,
            $resumen['horas_canceladas']
        );
    }

    public function test_employee_hours_are_calculated_independently(): void
    {
        // Permitir dos trabajadores en el turno.
        $this->turno->update(['plazas_necesarias' => 2]);

        // Crear a Ana.
        $ana = Empleado::create([
            'nombre' => 'Ana',
            'apellidos' => 'Prueba',
            'categoria_id' => $this->empleado->categoria_id,
            'activo' => true,
        ]);

        // Asignar a Ana al mismo turno que Carlos.
        $asignacionAna = Asignacion::create([
            'turno_id' => $this->turno->id,
            'empleado_id' => $ana->id,
            'estado' => Asignacion::ESTADO_CONFIRMADO,
        ]);

        // Ana registra 6 horas pendientes de validar.
        RegistroHora::create([
            'asignacion_id' => $asignacionAna->id,
            'inicio_real' => '2026-06-10 10:00:00',
            'fin_real' => '2026-06-10 16:00:00',
            'descanso_minutos' => 0,
            'horas_computables' => 6,
            'estado' => RegistroHora::ESTADO_PENDIENTE,
        ]);

        $servicio = new \App\Services\EmployeeHoursSummaryService();

        // Calcular cada empleado por separado.
        $carlos = $servicio->calcular(
            $this->empleado,
            '2026-06-01',
            '2026-06-30'
        );

        $resumenAna = $servicio->calcular(
            $ana,
            '2026-06-01',
            '2026-06-30'
        );

        // Carlos: 8 previstas, 7,5 validadas.
        $this->assertEquals(8, $carlos['horas_planificadas']);
        $this->assertEquals(7.5, $carlos['horas_realizadas']);
        $this->assertEquals(0, $carlos['horas_pendientes']);

        // Ana: 8 previstas, 6 pendientes, ninguna validada.
        $this->assertEquals(8, $resumenAna['horas_planificadas']);
        $this->assertEquals(0, $resumenAna['horas_realizadas']);
        $this->assertEquals(6, $resumenAna['horas_pendientes']);
    }

    public function test_employee_hours_summary_respects_date_range(): void
    {
        // Crear un turno de 6 horas en julio
        $turnoJulio = Turno::create([
            'proyecto_id' => $this->turno->proyecto_id,
            'instalacion_id' => $this->turno->instalacion_id,
            'actividad_id' => $this->turno->actividad_id,
            'categoria_id' => $this->turno->categoria_id,
            'fecha' => '2026-07-01',
            'hora_inicio' => Carbon::parse('2026-07-01 10:00:00'),
            'hora_fin' => Carbon::parse('2026-07-01 16:00:00'),
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);

        // Asignar el turno a Carlos
        $asignacion = Asignacion::create([
            'turno_id' => $turnoJulio->id,
            'empleado_id' => $this->empleado->id,
            'estado' => Asignacion::ESTADO_CONFIRMADO,
        ]);

        // Registrar 5,5 horas validadas
        RegistroHora::create([
            'asignacion_id' => $asignacion->id,
            'inicio_real' => '2026-07-01 10:00:00',
            'fin_real' => '2026-07-01 16:00:00',
            'descanso_minutos' => 30,
            'horas_computables' => 5.5,
            'estado' => RegistroHora::ESTADO_VALIDADO,
        ]);

        $servicio = new \App\Services\EmployeeHoursSummaryService();

        // Consultar junio
        $junio = $servicio->calcular(
            $this->empleado,
            '2026-06-01',
            '2026-06-30'
        );

        // Consultar julio
        $julio = $servicio->calcular(
            $this->empleado,
            '2026-07-01',
            '2026-07-31'
        );

        // Consultar ambos meses
        $total = $servicio->calcular(
            $this->empleado,
            '2026-06-01',
            '2026-07-31'
        );

        // Comprobar junio
        $this->assertEquals(8, $junio['horas_planificadas']);
        $this->assertEquals(7.5, $junio['horas_realizadas']);

        // Comprobar julio
        $this->assertEquals(6, $julio['horas_planificadas']);
        $this->assertEquals(5.5, $julio['horas_realizadas']);

        // Comprobar acumulado
        $this->assertEquals(14, $total['horas_planificadas']);
        $this->assertEquals(13, $total['horas_realizadas']);
    }

    public function test_employee_hours_separates_cancelled_and_draft_shifts(): void
    {
        // Turno cancelado de 6 horas
        $cancelado = $this->turno->replicate();

        $cancelado->fill([
            'fecha' => '2026-06-11',
            'hora_inicio' => '2026-06-11 10:00:00',
            'hora_fin' => '2026-06-11 16:00:00',
            'estado' => Turno::ESTADO_CANCELADO,
        ]);

        $cancelado->save();

        Asignacion::create([
            'turno_id' => $cancelado->id,
            'empleado_id' => $this->empleado->id,
            'estado' => Asignacion::ESTADO_CANCELADO,
        ]);

        // Turno en borrador de 4 horas
        $borrador = $this->turno->replicate();

        $borrador->fill([
            'fecha' => '2026-06-12',
            'hora_inicio' => '2026-06-12 10:00:00',
            'hora_fin' => '2026-06-12 14:00:00',
            'estado' => Turno::ESTADO_BORRADOR,
        ]);

        $borrador->save();

        Asignacion::create([
            'turno_id' => $borrador->id,
            'empleado_id' => $this->empleado->id,
            'estado' => Asignacion::ESTADO_ASIGNADO,
        ]);

        // Calcular resumen de junio
        $servicio = new \App\Services\EmployeeHoursSummaryService();

        $resumen = $servicio->calcular(
            $this->empleado,
            '2026-06-01',
            '2026-06-30'
        );

        // Solo cuentan las horas publicadas
        $this->assertEquals(8, $resumen['horas_planificadas']);

        // Horas realmente trabajadas y validadas
        $this->assertEquals(7.5, $resumen['horas_realizadas']);

        // Horas pendientes
        $this->assertEquals(0, $resumen['horas_pendientes']);

        // Horas canceladas: solo historial
        $this->assertEquals(6, $resumen['horas_canceladas']);

        // Horas todavía en borrador
        $this->assertEquals(4, $resumen['horas_borrador']);
    }

    public function test_employee_hours_separates_validated_and_pending(): void
    {
        // Carlos ya tiene 8 h planificadas y 7,5 h validadas.
        // Creamos otro turno de 4 horas.
        $turnoPendiente = $this->turno->replicate();

        $turnoPendiente->fill([
            'fecha' => '2026-06-11',
            'hora_inicio' => '2026-06-11 10:00:00',
            'hora_fin' => '2026-06-11 14:00:00',
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);

        $turnoPendiente->save();

        // Asignación del mismo trabajador
        $asignacion = Asignacion::create([
            'turno_id' => $turnoPendiente->id,
            'empleado_id' => $this->empleado->id,
            'estado' => Asignacion::ESTADO_CONFIRMADO,
        ]);

        // Registra 3,5 horas pendientes de validar
        RegistroHora::create([
            'asignacion_id' => $asignacion->id,
            'inicio_real' => '2026-06-11 10:00:00',
            'fin_real' => '2026-06-11 14:00:00',
            'descanso_minutos' => 30,
            'horas_computables' => 3.5,
            'estado' => RegistroHora::ESTADO_PENDIENTE,
        ]);

        $servicio = new \App\Services\EmployeeHoursSummaryService();

        $resumen = $servicio->calcular(
            $this->empleado,
            '2026-06-01',
            '2026-06-30'
        );

        // 8 + 4 horas planificadas
        $this->assertEquals(12, $resumen['horas_planificadas']);

        // Solo las 7,5 horas validadas
        $this->assertEquals(7.5, $resumen['horas_realizadas']);

        // Las 3,5 horas pendientes por separado
        $this->assertEquals(3.5, $resumen['horas_pendientes']);

        $this->assertEquals(0, $resumen['horas_canceladas']);
        $this->assertEquals(0, $resumen['horas_borrador']);
    }

    public function test_employee_inherits_category_rate_and_reverts_after_temporary_rate(): void
    {
        // Eliminar las tarifas del escenario inicial de prueba.
        TarifaCoste::query()->delete();

        // Tarifa general de la categoría: 15 €/hora.
        TarifaCoste::create([
            'categoria_id' => $this->empleado->categoria_id,
            'empleado_id' => null,
            'coste_hora' => 15,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        // Excepción temporal del empleado durante el verano.
        TarifaCoste::create([
            'empleado_id' => $this->empleado->id,
            'categoria_id' => null,
            'coste_hora' => 22,
            'fecha_inicio' => '2026-07-01',
            'fecha_fin' => '2026-08-31',
        ]);

        // Junio: tarifa de categoría.
        $this->assertEquals(
            15,
            $this->empleado->tarifaEnFecha('2026-06-30')
        );

        // Primer día de julio: tarifa personalizada.
        $this->assertEquals(
            22,
            $this->empleado->tarifaEnFecha('2026-07-01')
        );

        // Último día de agosto: sigue la personalizada.
        $this->assertEquals(
            22,
            $this->empleado->tarifaEnFecha('2026-08-31')
        );

        // Septiembre: vuelve automáticamente a la categoría.
        $this->assertEquals(
            15,
            $this->empleado->tarifaEnFecha('2026-09-01')
        );
    }

    public function test_project_costs_respect_temporary_employee_rates(): void
    {
        // Limpiar tarifas iniciales de este escenario.
        TarifaCoste::query()->delete();

        // Tarifa habitual de categoría: 15 €/hora.
        TarifaCoste::create([
            'categoria_id' => $this->empleado->categoria_id,
            'empleado_id' => null,
            'coste_hora' => 15,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        // Excepción de verano: 22 €/hora.
        TarifaCoste::create([
            'empleado_id' => $this->empleado->id,
            'categoria_id' => null,
            'coste_hora' => 22,
            'fecha_inicio' => '2026-07-01',
            'fecha_fin' => '2026-08-31',
        ]);

        // El escenario inicial ya incluye un turno en junio.
        // Añadimos otro en julio y otro en septiembre.
        foreach (['2026-07-10', '2026-09-10'] as $fecha) {

            $turno = $this->turno->replicate();

            $turno->fill([
                'fecha' => $fecha,
                'hora_inicio' => Carbon::parse("$fecha 10:00:00"),
                'hora_fin' => Carbon::parse("$fecha 18:00:00"),
                'estado' => Turno::ESTADO_PUBLICADO,
            ]);

            $turno->save();

            $asignacion = Asignacion::create([
                'turno_id' => $turno->id,
                'empleado_id' => $this->empleado->id,
                'estado' => Asignacion::ESTADO_CONFIRMADO,
            ]);

            RegistroHora::create([
                'asignacion_id' => $asignacion->id,
                'inicio_real' => Carbon::parse("$fecha 10:00:00"),
                'fin_real' => Carbon::parse("$fecha 18:00:00"),
                'descanso_minutos' => 30,
                'horas_computables' => 7.5,
                'estado' => RegistroHora::ESTADO_VALIDADO,
            ]);
        }

        // Consultar los costes de cada mes por separado.
        $junio = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-06-01',
            '2026-06-30'
        );

        $julio = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-07-01',
            '2026-07-31'
        );

        $septiembre = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-09-01',
            '2026-09-30'
        );

        // JUNIO: 15 €/hora.
        $this->assertEquals(120, $junio['coste_personal_previsto']);
        $this->assertEquals(112.5, $junio['coste_personal_real']);

        // JULIO: 22 €/hora.
        $this->assertEquals(176, $julio['coste_personal_previsto']);
        $this->assertEquals(165, $julio['coste_personal_real']);

        // SEPTIEMBRE: vuelve a 15 €/hora.
        $this->assertEquals(120, $septiembre['coste_personal_previsto']);
        $this->assertEquals(112.5, $septiembre['coste_personal_real']);
    }

    public function test_updating_historical_rate_recalculates_past_project_costs(): void
    {
        // 1. Consultar los costes originales de junio.
        $antes = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-06-01',
            '2026-06-30'
        );

        $this->assertEquals(120, $antes['coste_personal_previsto']);
        $this->assertEquals(112.5, $antes['coste_personal_real']);

        // 2. Modificar la tarifa histórica de 15 € a 25 €.
        $tarifa = TarifaCoste::where(
            'empleado_id',
            $this->empleado->id
        )->firstOrFail();

        $tarifa->coste_hora = 25;
        $tarifa->save();

        // 3. Consultar nuevamente el mismo período.
        $despues = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-06-01',
            '2026-06-30'
        );

        // 4. Comprobar si los costes han cambiado.
        $this->assertEquals(200, $despues['coste_personal_previsto']);
        $this->assertEquals(187.5, $despues['coste_personal_real']);
    }

    public function test_temporary_override_restores_previous_employee_rate(): void
    {
        // El escenario inicial ya tiene una tarifa individual
        // de 15 €/hora desde el 01/01/2026, sin fecha de fin.

        $tarifaOriginal = TarifaCoste::where(
            'empleado_id',
            $this->empleado->id
        )->firstOrFail();

        // Crear una excepción temporal de 22 €/hora.
        app(\App\Services\CostRatePeriodService::class)
            ->crearExcepcionTemporalEmpleado(
                $this->empleado->id,
                22.0,
                '2026-07-01',
                '2026-08-31'
            );

        // La tarifa original debe terminar el 30 de junio.
        $tarifaOriginal->refresh();

        $this->assertEquals(
            '2026-06-30',
            $tarifaOriginal->fecha_fin->toDateString()
        );

        // Deben existir tres períodos.
        $this->assertEquals(
            3,
            TarifaCoste::where(
                'empleado_id',
                $this->empleado->id
            )->count()
        );

        // Comprobar las tarifas aplicadas.
        $this->assertEquals(
            15,
            $this->empleado->tarifaEnFecha('2026-06-30')
        );

        $this->assertEquals(
            22,
            $this->empleado->tarifaEnFecha('2026-07-01')
        );

        $this->assertEquals(
            22,
            $this->empleado->tarifaEnFecha('2026-08-31')
        );

        $this->assertEquals(
            15,
            $this->empleado->tarifaEnFecha('2026-09-01')
        );
    }

    public function test_temporary_override_rejects_conflicts_without_modifying_rates(): void
    {
        // Tarifa original: 15 €/hora desde enero.
        $original = TarifaCoste::where(
            'empleado_id',
            $this->empleado->id
        )->firstOrFail();

        // Simulamos una tarifa futura que ya existe.
        TarifaCoste::create([
            'empleado_id' => $this->empleado->id,
            'coste_hora' => 30,
            'fecha_inicio' => '2026-08-01',
            'fecha_fin' => null,
        ]);

        // Intentamos crear una excepción que entra en conflicto.
        try {
            app(\App\Services\CostRatePeriodService::class)
                ->crearExcepcionTemporalEmpleado(
                    $this->empleado->id,
                    22.0,
                    '2026-07-01',
                    '2026-08-31'
                );

            $this->fail('Se esperaba un error por solapamiento.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('fecha_inicio', $e->errors());
        }

        // La tarifa original debe seguir intacta.
        $original->refresh();

        $this->assertNull($original->fecha_fin);
        $this->assertEquals(15, $original->coste_hora);

        // No se debe haber creado ninguna tarifa adicional.
        $this->assertEquals(
            2,
            TarifaCoste::where(
                'empleado_id',
                $this->empleado->id
            )->count()
        );
    }
    public function test_movimientos_economicos_respetan_rango_de_fechas(): void
    {
        // Movimientos anteriores al período.
        MovimientoEconomico::create([
            'proyecto_id' => $this->proyecto->id,
            'tipo' => MovimientoEconomico::TIPO_INGRESO,
            'fecha' => '2026-05-31',
            'concepto' => 'Ingreso anterior',
            'importe' => 500,
        ]);

        // Movimientos en el último día del período.
        MovimientoEconomico::create([
            'proyecto_id' => $this->proyecto->id,
            'tipo' => MovimientoEconomico::TIPO_GASTO,
            'fecha' => '2026-06-30',
            'concepto' => 'Gasto último día',
            'importe' => 50,
        ]);

        // Movimientos posteriores al período.
        MovimientoEconomico::create([
            'proyecto_id' => $this->proyecto->id,
            'tipo' => MovimientoEconomico::TIPO_GASTO,
            'fecha' => '2026-07-01',
            'concepto' => 'Gasto posterior',
            'importe' => 200,
        ]);

        // Junio: incluye el 10 y el 30, excluye mayo y julio.
        $junio = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-06-01',
            '2026-06-30'
        );

        $this->assertEquals(1000, $junio['ingresos_totales']);
        $this->assertEquals(150, $junio['gastos_adicionales']);
        $this->assertEquals(737.50, $junio['resultado_estimado']);

        // Período sin movimientos ni turnos.
        $enero = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-01-01',
            '2026-01-31'
        );

        $this->assertEquals(0, $enero['ingresos_totales']);
        $this->assertEquals(0, $enero['gastos_adicionales']);
        $this->assertEquals(0, $enero['resultado_estimado']);
        $this->assertEquals(0, $enero['horas_realizadas']);
    }
    public function test_informe_por_instalacion_excluye_movimientos_generales(): void
    {
        $instalacionA = $this->turno->instalacion_id;

        $instalacionB = Instalacion::create([
            'cliente_id' => $this->proyecto->cliente_id,
            'nombre' => 'Piscina Secundaria',
        ]);

        // Movimiento específico de la piscina A.
        MovimientoEconomico::create([
            'proyecto_id' => $this->proyecto->id,
            'instalacion_id' => $instalacionA,
            'tipo' => MovimientoEconomico::TIPO_INGRESO,
            'fecha' => '2026-06-10',
            'concepto' => 'Ingreso piscina A',
            'importe' => 300,
        ]);

        // Movimiento específico de la piscina B.
        MovimientoEconomico::create([
            'proyecto_id' => $this->proyecto->id,
            'instalacion_id' => $instalacionB->id,
            'tipo' => MovimientoEconomico::TIPO_INGRESO,
            'fecha' => '2026-06-10',
            'concepto' => 'Ingreso piscina B',
            'importe' => 500,
        ]);

        // El setUp ya incluye ingresos generales de 1000 €
        // y gastos generales de 100 €.

        $informeA = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-06-01',
            '2026-06-30',
            $instalacionA
        );

        $informeB = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-06-01',
            '2026-06-30',
            $instalacionB->id
        );

        $informeGlobal = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-06-01',
            '2026-06-30'
        );

        $this->assertEquals(300, $informeA['ingresos_totales']);
        $this->assertEquals(0, $informeA['gastos_adicionales']);

        $this->assertEquals(500, $informeB['ingresos_totales']);
        $this->assertEquals(0, $informeB['gastos_adicionales']);

        $this->assertEquals(1800, $informeGlobal['ingresos_totales']);
        $this->assertEquals(100, $informeGlobal['gastos_adicionales']);

        // La suma de los informes individuales no debe incluir
        // los movimientos generales del proyecto.
        $this->assertEquals(
            800,
            $informeA['ingresos_totales'] + $informeB['ingresos_totales']
        );

        // Los costes reales pertenecen a la instalación del turno.
        $this->assertEquals(112.50, $informeA['coste_personal_real']);
        $this->assertEquals(0, $informeB['coste_personal_real']);
        $this->assertEquals(112.50, $informeGlobal['coste_personal_real']);

        // Resultado = ingresos - coste real - gastos adicionales.
        $this->assertEquals(187.50, $informeA['resultado_estimado']);
        $this->assertEquals(500, $informeB['resultado_estimado']);
        $this->assertEquals(1587.50, $informeGlobal['resultado_estimado']);
    }
    public function test_resultado_economico_respeta_redondeo_monetario(): void
    {
        // Tarifa que genera un coste con tres decimales:
        // 3,75 h × 14,50 € = 54,375 €.
        TarifaCoste::where('empleado_id', $this->empleado->id)
            ->update(['coste_hora' => 14.50]);

        RegistroHora::query()
            ->update(['horas_computables' => 3.75]);

        // El setUp ya contiene 1.000 € de ingresos
        // y 100 € de gastos adicionales.
        $informe = $this->econService->calcularInformeProyecto(
            $this->proyecto,
            '2026-06-01',
            '2026-06-30'
        );

        $this->assertEquals(54.38, $informe['coste_personal_real']);
        $this->assertEquals(1000, $informe['ingresos_totales']);
        $this->assertEquals(100, $informe['gastos_adicionales']);

        // 1.000 - 54,38 - 100 = 845,62 €.
        $this->assertEquals(845.62, $informe['resultado_estimado']);
    }
    public function test_jornada_semanal_calcula_diferencia_contrato_y_horas_validadas(): void
    {
        // El escenario existente tiene 7,5 horas validadas.
        $contrato = Contrato::where('empleado_id', $this->empleado->id)
            ->firstOrFail();

        $contrato->update([
            'jornada_semanal_horas' => 37,
        ]);

        $servicio = new \App\Services\JornadaSemanalService();

        // Semana completa: lunes 8 a domingo 14 de junio.
        $resultado = $servicio->calcular(
            $this->empleado,
            '2026-06-08'
        );

        $this->assertEquals(37, $resultado['jornada_contractual']);
        $this->assertEquals(7.5, $resultado['horas_validadas']);
        $this->assertEquals(-29.5, $resultado['diferencia_semanal']);
    }

    public function test_bolsa_de_horas_acumula_diferencias_semanales(): void
    {
        $contrato = Contrato::where('empleado_id', $this->empleado->id)
            ->firstOrFail();

        $contrato->update([
            'jornada_semanal_horas' => 37,
        ]);

        $servicio = new \App\Services\JornadaSemanalService();

        $resultado = $servicio->calcularAcumulado(
            $this->empleado,
            '2026-06-08',
            '2026-06-21',
            0
        );

        $this->assertEquals(-29.5, $resultado['semanas'][0]['diferencia_semanal']);
        $this->assertEquals(-37, $resultado['semanas'][1]['diferencia_semanal']);
        $this->assertEquals(-66.5, $resultado['saldo_final']);
    }
    public function test_bolsa_de_horas_respeta_saldo_inicial(): void
    {
        $contrato = Contrato::where('empleado_id', $this->empleado->id)
            ->firstOrFail();

        $contrato->update([
            'jornada_semanal_horas' => 37,
        ]);

        $servicio = new \App\Services\JornadaSemanalService();

        $resultado = $servicio->calcularAcumulado(
            $this->empleado,
            '2026-06-08',
            '2026-06-21',
            10
        );

        // Saldo inicial +10, diferencias -29,5 y -37.
        $this->assertEquals(10, $resultado['saldo_inicial']);
        $this->assertEquals(-19.5, $resultado['semanas'][0]['saldo_acumulado']);
        $this->assertEquals(-56.5, $resultado['saldo_final']);
    }

    public function test_csv_jornadas_exporta_horas_validadas_y_diferencia_semanal(): void
    {
        foreach ([
            ['11:00', '12:00', \App\Models\Sustitucion::PAGO_EMPRESA],
            ['17:00', '18:00', \App\Models\Sustitucion::PAGO_EMPRESA_DESCUENTO_HORAS],
        ] as [$inicio, $fin, $modalidad]) {
            $ausencia = \App\Models\Ausencia::create([
                'empleado_id' => $this->empleado->id,
                'tipo' => \App\Models\Ausencia::TIPO_PERMISO,
                'estado' => \App\Models\Ausencia::ESTADO_APROBADA,
                'fecha_hora_inicio' => Carbon::parse("2026-06-10 $inicio", 'Europe/Madrid')->utc(),
                'fecha_hora_fin' => Carbon::parse("2026-06-10 $fin", 'Europe/Madrid')->utc(),
            ]);
            \App\Models\Sustitucion::create(['ausencia_id' => $ausencia->id, 'modalidad_pago' => $modalidad]);
        }

        // Jornada contractual de 37 horas.
        Contrato::where('empleado_id', $this->empleado->id)
            ->update(['jornada_semanal_horas' => 37]);

        $rol = \App\Models\Role::firstOrCreate(
            ['name' => \App\Models\Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = \App\Models\User::factory()->create();
        $admin->roles()->attach($rol->id);

        $salida = fopen('php://temp', 'w+');

        fwrite($salida, "\xEF\xBB\xBF");

        fputcsv($salida, [
            'Empleado',
            'Semana',
            'Jornada contractual',
            'Horas planificadas',
            'Horas pendientes',
            'Horas validadas',
            'Diferencia semanal',
            'Bolsa acumulada',
            'Estado',
        ], ';');

        fputcsv($salida, [
            'Carlos García',
            '2026-06-08',
            '37,00',
            '8,00',
            '0,00',
            '7,50',
            '-29,50',
            'Pendiente de apertura',
            'Provisional',
        ], ';');

        rewind($salida);
        $contenidoEsperado = stream_get_contents($salida);
        fclose($salida);

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Livewire\Rrhh\JornadasIndex::class)
            ->call('exportarCsv', '2026-06-08')
            ->assertFileDownloaded(
                'jornadas-2026-06-08.csv',
                $this->csvJornadasConDetalle($contenidoEsperado, [10 => '8,00', 11 => '7,50', 13 => '1,00', 14 => '1,00'], '-29,00', '1,00', '-1,00')
            );
    }

    public function test_jornada_sin_registros_conserva_diferencia_provisional_negativa(): void
    {
        $servicio = new \App\Services\JornadaSemanalService();

        // Semana sin turnos, con contrato vigente de 40 horas.
        // El resultado todavía no está consolidado.
        $resultado = $servicio->calcular(
            $this->empleado,
            '2026-06-22'
        );

        $this->assertEquals(40, $resultado['jornada_contractual']);
        $this->assertEquals(0, $resultado['horas_validadas']);
        $this->assertEquals(-40, $resultado['diferencia_semanal']);
    }

    public function test_cierre_jornada_guarda_resultado_semanal_y_responsable(): void
    {
        $usuario = \App\Models\User::factory()->create();

        $cierre = \Illuminate\Support\Facades\DB::table('cierres_jornadas')
            ->insertGetId([
                'empleado_id' => $this->empleado->id,
                'semana_inicio' => '2026-06-08',
                'datos_consolidados' => json_encode([
                    'jornada_contractual' => 40,
                    'horas_validadas' => 7.5,
                    'diferencia_semanal' => -32.5,
                ]),
                'cerrado_por' => $usuario->id,
                'cerrado_en' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        $this->assertDatabaseHas('cierres_jornadas', [
            'id' => $cierre,
            'empleado_id' => $this->empleado->id,
            'semana_inicio' => '2026-06-08',
            'cerrado_por' => $usuario->id,
        ]);
    }

    public function test_cierre_jornada_impide_duplicar_empleado_y_semana(): void
    {
        $usuario = \App\Models\User::factory()->create();

        $datos = [
            'empleado_id' => $this->empleado->id,
            'semana_inicio' => '2026-06-08',
            'datos_consolidados' => json_encode([
                'jornada_contractual' => 40,
                'horas_validadas' => 7.5,
                'diferencia_semanal' => -32.5,
            ]),
            'cerrado_por' => $usuario->id,
            'cerrado_en' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        \Illuminate\Support\Facades\DB::table('cierres_jornadas')
            ->insert($datos);

        $this->expectException(
            \Illuminate\Database\UniqueConstraintViolationException::class
        );

        \Illuminate\Support\Facades\DB::table('cierres_jornadas')
            ->insert($datos);
    }

    public function test_rrhh_puede_cerrar_semana_con_diferencia_negativa(): void
    {
        $rol = \App\Models\Role::firstOrCreate(
            ['name' => \App\Models\Role::RRHH],
            ['display_name' => 'Recursos Humanos']
        );

        $usuario = \App\Models\User::factory()->create();
        $usuario->roles()->attach($rol->id);

        \Illuminate\Support\Facades\Auth::login($usuario);

        Contrato::where('empleado_id', $this->empleado->id)
            ->update(['jornada_semanal_horas' => 37]);

        $cierre = app(\App\Services\JornadaClosingService::class)
            ->cerrarSemana(
                $this->empleado,
                '2026-06-08',
                $usuario
            );

        $this->assertDatabaseHas('cierres_jornadas', [
            'id' => $cierre->id,
            'empleado_id' => $this->empleado->id,
            'semana_inicio' => '2026-06-08',
            'cerrado_por' => $usuario->id,
        ]);

        $datos = json_decode($cierre->datos_consolidados, true);

        $this->assertEquals(37, $datos['jornada_contractual']);
        $this->assertEquals(7.5, $datos['horas_validadas']);
        $this->assertEquals(-29.5, $datos['diferencia_semanal']);
    }

    public function test_planificador_no_puede_cerrar_jornadas(): void
    {
        $rol = \App\Models\Role::firstOrCreate(
            ['name' => \App\Models\Role::PLANNER],
            ['display_name' => 'Planificador']
        );

        $usuario = \App\Models\User::factory()->create();
        $usuario->roles()->attach($rol->id);

        $this->actingAs($usuario);

        $this->expectException(
            \Illuminate\Auth\Access\AuthorizationException::class
        );

        app(\App\Services\JornadaClosingService::class)
            ->cerrarSemana(
                $this->empleado,
                '2026-06-08',
                $usuario
            );
    }

    public function test_rrhh_no_puede_cerrar_semana_con_horas_pendientes(): void
    {
        $rol = \App\Models\Role::firstOrCreate(
            ['name' => \App\Models\Role::RRHH],
            ['display_name' => 'Recursos Humanos']
        );

        $usuario = \App\Models\User::factory()->create();
        $usuario->roles()->attach($rol->id);

        $this->actingAs($usuario);

        // Convertimos el registro del escenario inicial en pendiente.
        RegistroHora::query()
            ->whereHas('asignacion', function ($query) {
                $query->where('empleado_id', $this->empleado->id);
            })
            ->update([
                'estado' => RegistroHora::ESTADO_PENDIENTE,
            ]);

        $this->expectException(
            \Illuminate\Validation\ValidationException::class
        );

        app(\App\Services\JornadaClosingService::class)
            ->cerrarSemana(
                $this->empleado,
                '2026-06-08',
                $usuario
            );
    }

    public function test_rrhh_no_puede_cerrar_dos_veces_la_misma_semana(): void
    {
        $rol = \App\Models\Role::firstOrCreate(
            ['name' => \App\Models\Role::RRHH],
            ['display_name' => 'Recursos Humanos']
        );

        $usuario = \App\Models\User::factory()->create();
        $usuario->roles()->attach($rol->id);

        $this->actingAs($usuario);

        $servicio = app(\App\Services\JornadaClosingService::class);

        // Primer cierre válido.
        $servicio->cerrarSemana(
            $this->empleado,
            '2026-06-08',
            $usuario
        );

        $this->assertDatabaseCount('cierres_jornadas', 1);

        // Un segundo cierre debe rechazarse.
        $this->expectException(
            \Illuminate\Validation\ValidationException::class
        );

        $servicio->cerrarSemana(
            $this->empleado,
            '2026-06-08',
            $usuario
        );
    }

    public function test_rrhh_no_puede_cerrar_semana_futura(): void
    {
        $rol = \App\Models\Role::firstOrCreate(
            ['name' => \App\Models\Role::RRHH],
            ['display_name' => 'Recursos Humanos']
        );

        $usuario = \App\Models\User::factory()->create();
        $usuario->roles()->attach($rol->id);

        $this->actingAs($usuario);

        $lunesFuturo = now()
            ->addWeeks(2)
            ->startOfWeek()
            ->toDateString();

        $this->expectException(
            \Illuminate\Validation\ValidationException::class
        );

        app(\App\Services\JornadaClosingService::class)
            ->cerrarSemana(
                $this->empleado,
                $lunesFuturo,
                $usuario
            );
    }

    public function test_cierre_jornada_conserva_horas_planificadas_y_pendientes(): void
    {
        $rol = \App\Models\Role::firstOrCreate(
            ['name' => \App\Models\Role::RRHH],
            ['display_name' => 'Recursos Humanos']
        );

        $usuario = \App\Models\User::factory()->create();
        $usuario->roles()->attach($rol->id);

        $this->actingAs($usuario);

        $cierre = app(\App\Services\JornadaClosingService::class)
            ->cerrarSemana(
                $this->empleado,
                '2026-06-08',
                $usuario
            );

        $datos = json_decode($cierre->datos_consolidados, true);

        $this->assertArrayHasKey('horas_planificadas', $datos);
        $this->assertArrayHasKey('horas_pendientes', $datos);

        $this->assertEquals(8, $datos['horas_planificadas']);
        $this->assertEquals(0, $datos['horas_pendientes']);
    }

    public function test_csv_jornada_cerrada_conserva_horas_planificadas_tras_modificar_turno(): void
    {
        $rol = \App\Models\Role::firstOrCreate(
            ['name' => \App\Models\Role::RRHH],
            ['display_name' => 'Recursos Humanos']
        );

        $rrhh = \App\Models\User::factory()->create();
        $rrhh->roles()->attach($rol->id);

        $this->actingAs($rrhh);

        // Cerramos la semana con un turno planificado de 8 horas.
        app(\App\Services\JornadaClosingService::class)
            ->cerrarSemana(
                $this->empleado,
                '2026-06-08',
                $rrhh
            );

        // Simulamos una modificación posterior del turno a 10 horas.
        $this->turno->update([
            'hora_fin' => Carbon::parse(
                '2026-06-10 20:00:00',
                'Europe/Madrid'
            ),
        ]);

        $salida = fopen('php://temp', 'w+');

        fwrite($salida, "\xEF\xBB\xBF");

        fputcsv($salida, [
            'Empleado',
            'Semana',
            'Jornada contractual',
            'Horas planificadas',
            'Horas pendientes',
            'Horas validadas',
            'Diferencia semanal',
            'Bolsa acumulada',
            'Estado',
        ], ';');

        fputcsv($salida, [
            'Carlos García',
            '2026-06-08',
            '40,00',
            '8,00',
            '0,00',
            '7,50',
            '-32,50',
            'Pendiente de apertura',
            'Cerrada',
        ], ';');

        rewind($salida);
        $contenidoEsperado = stream_get_contents($salida);
        fclose($salida);

        \Livewire\Livewire::actingAs($rrhh)
            ->test(\App\Livewire\Rrhh\JornadasIndex::class)
            ->call('exportarCsv', '2026-06-08')
            ->assertFileDownloaded(
                'jornadas-2026-06-08.csv',
                $this->csvJornadasConDetalle($contenidoEsperado, [10 => '8,00', 11 => '7,50'], '-32,00')
            );
        // La pantalla también debe conservar las 8 horas planificadas
        // cuando el turno original se modifica después del cierre.
        $respuesta = $this->actingAs($rrhh)
            ->get('/rrhh/jornadas?semana=2026-06-08');

        $respuesta->assertOk()
            ->assertSee('Cerrada');

        $this->assertMatchesRegularExpression(
            '/<td class="p-3">\s*8,00 h\s*<\/td>/',
            $respuesta->getContent()
        );
    }
}
