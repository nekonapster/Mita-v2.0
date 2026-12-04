<?php

namespace Tests\Feature;

use App\Livewire\Economics\ServiceReportManager;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceReportManagerTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuarioConRol(string $rol): User
    {
        $role = Role::firstOrCreate(
            ['name' => $rol],
            ['display_name' => ucfirst($rol)]
        );

        $usuario = User::factory()->create();

        $usuario->roles()->attach($role->id);

        return $usuario;
    }

    public function test_contabilidad_puede_acceder_a_informes_de_svc(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertStatus(200)
            ->assertSee('Informes de SVC');
    }
    public function test_el_acceso_a_informes_de_svc_respeta_los_permisos(): void
    {
        $permisos = [
            Role::SUPERADMIN => 200,
            Role::ADMIN => 200,
            Role::ACCOUNTANT => 200,
            Role::RRHH => 200,
            Role::PLANNER => 403,
            Role::COORDINATOR => 403,
            Role::EMPLOYEE => 403,
        ];

        foreach ($permisos as $rol => $estadoEsperado) {
            $usuario = $this->crearUsuarioConRol($rol);

            Livewire::actingAs($usuario)
                ->test(ServiceReportManager::class)
                ->assertStatus($estadoEsperado);
        }
    }
    public function test_el_gate_de_informes_svc_respeta_los_permisos(): void
    {
        $permisos = [
            Role::SUPERADMIN => true,
            Role::ADMIN => true,
            Role::ACCOUNTANT => true,
            Role::RRHH => true,
            Role::PLANNER => false,
            Role::COORDINATOR => false,
            Role::EMPLOYEE => false,
        ];

        $this->assertTrue(
            \Illuminate\Support\Facades\Gate::has('consultarInformesSVC')
        );

        foreach ($permisos as $rol => $permitido) {
            $usuario = $this->crearUsuarioConRol($rol);

            $this->assertSame(
                $permitido,
                \Illuminate\Support\Facades\Gate::forUser($usuario)
                    ->allows('consultarInformesSVC'),
                "Permiso incorrecto para el rol: {$rol}"
            );
        }
    }
    public function test_el_informe_inicializa_correctamente_los_filtros(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $this->travelTo(
            \Carbon\Carbon::parse(
                '2026-12-03 15:45:00',
                'Europe/Madrid'
            )
        );

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertSet('proyectoId', null)
            ->assertSet('instalacionId', null)
            ->assertSet('actividadId', null)
            ->assertSet('fechaDesde', '2026-12-01')
            ->assertSet('fechaHasta', '2026-12-31')
            ->assertSet('informe', null);
    }
    public function test_puede_visualizar_los_proyectos_disponibles(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $clienteA = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Mairena',
        ]);

        $clienteB = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Tomares',
        ]);

        \App\Models\Proyecto::create([
            'cliente_id' => $clienteA->id,
            'nombre' => 'Servicios deportivos Mairena',
            'fecha_inicio' => '2026-01-01',
        ]);

        \App\Models\Proyecto::create([
            'cliente_id' => $clienteB->id,
            'nombre' => 'Servicios deportivos Tomares',
            'fecha_inicio' => '2026-01-01',
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertSee('Seleccionar proyecto')
            ->assertSee('Servicios deportivos Mairena')
            ->assertSee('Ayuntamiento de Mairena')
            ->assertSee('Servicios deportivos Tomares')
            ->assertSee('Ayuntamiento de Tomares')
            ->assertSet('proyectoId', null);
    }
    public function test_las_instalaciones_dependen_del_proyecto_seleccionado(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyectoA = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato A',
            'fecha_inicio' => '2026-01-01',
        ]);

        $proyectoB = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato B',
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

        $proyectoA->instalaciones()->attach($instalacionA->id);
        $proyectoB->instalaciones()->attach($instalacionB->id);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)

            // Sin proyecto seleccionado.
            ->assertSet('instalacionId', null)
            ->assertDontSee('Centro Acuático Cavaleri')
            ->assertDontSee('Polideportivo Francisco León')

            // Seleccionamos el primer proyecto.
            ->set('proyectoId', $proyectoA->id)
            ->assertSee('Todas las instalaciones')
            ->assertSee('Centro Acuático Cavaleri')
            ->assertDontSee('Polideportivo Francisco León')

            // Seleccionamos una instalación.
            ->set('instalacionId', $instalacionA->id)
            ->assertSet('instalacionId', $instalacionA->id)

            // Cambiamos de proyecto.
            ->set('proyectoId', $proyectoB->id)
            ->assertSet('instalacionId', null)
            ->assertSee('Polideportivo Francisco León')
            ->assertDontSee('Centro Acuático Cavaleri')

            // Eliminamos la selección del proyecto.
            ->set('proyectoId', null)
            ->assertSet('instalacionId', null)
            ->assertDontSee('Centro Acuático Cavaleri')
            ->assertDontSee('Polideportivo Francisco León');
    }

    public function test_el_formulario_muestra_las_actividades_y_el_periodo_de_consulta(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        \App\Models\Actividad::create([
            'nombre' => 'Socorrismo y Vigilancia Acuática',
            'activo' => true,
        ]);

        \App\Models\Actividad::create([
            'nombre' => 'Administración o Recepción',
            'activo' => true,
        ]);

        \App\Models\Actividad::create([
            'nombre' => 'Actividad histórica',
            'activo' => false,
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertSee('Todas las actividades')
            ->assertSee('Socorrismo y Vigilancia Acuática')
            ->assertSee('Administración o Recepción')
            ->assertSee('Actividad histórica')
            ->assertSee('wire:model.live.number="actividadId"', false)
            ->assertSee('wire:model.live="fechaDesde"', false)
            ->assertSee('wire:model.live="fechaHasta"', false)
            ->assertSee('Generar informe')
            ->assertSet('actividadId', null);
    }

    public function test_no_puede_generar_un_informe_sin_los_campos_obligatorios(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', null)
            ->set('fechaDesde', '')
            ->set('fechaHasta', '')
            ->call('generarInforme')
            ->assertHasErrors([
                'proyectoId' => 'required',
                'fechaDesde' => 'required',
                'fechaHasta' => 'required',
            ])
            ->assertSet('informe', null);
    }

    public function test_no_puede_generar_un_informe_con_un_proyecto_inexistente(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', 999999)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasErrors([
                'proyectoId' => 'exists',
            ])
            ->assertSet('informe', null);
    }

    public function test_no_puede_generar_un_informe_con_una_instalacion_inexistente(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('instalacionId', 999999)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasErrors([
                'instalacionId' => 'exists',
            ])
            ->assertSet('informe', null);
    }

    public function test_no_puede_generar_un_informe_con_una_instalacion_de_otro_proyecto(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyectoA = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato A',
            'fecha_inicio' => '2026-01-01',
        ]);

        $proyectoB = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato B',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacion = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $proyectoB->instalaciones()->attach($instalacion->id);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyectoA->id)
            ->set('instalacionId', $instalacion->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasErrors(['instalacionId'])
            ->assertSet('informe', null);
    }

    public function test_no_puede_generar_un_informe_con_una_actividad_inexistente(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('actividadId', 999999)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasErrors([
                'actividadId' => 'exists',
            ])
            ->assertSet('informe', null);
    }

    public function test_no_puede_generar_un_informe_con_fechas_invalidas(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '01/11/2026')
            ->set('fechaHasta', '2026-11-31')
            ->call('generarInforme')
            ->assertHasErrors([
                'fechaDesde' => 'date_format',
                'fechaHasta' => 'date_format',
            ])
            ->assertSet('informe', null);
    }

    public function test_no_puede_generar_un_informe_con_fechas_invertidas(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-30')
            ->set('fechaHasta', '2026-11-01')
            ->call('generarInforme')
            ->assertHasErrors([
                'fechaHasta' => 'after_or_equal',
            ])
            ->assertSet('informe', null);
    }


    public function test_puede_generar_un_informe_de_servicios_prestados(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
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
            'fecha' => '2026-11-15',
            'hora_inicio' => '2026-11-15 10:00:00',
            'hora_fin' => '2026-11-15 18:00:00',
            'plazas_necesarias' => 1,
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Empleado',
            'apellidos' => 'Prueba',
            'dni' => '12345678Z',
            'categoria_id' => $categoria->id,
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

        \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('instalacionId', $instalacion->id)
            ->set('actividadId', $actividad->id)
            ->set('fechaDesde', '2026-11-15')
            ->set('fechaHasta', '2026-11-15')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->assertSet('informe.turnos_planificados', 1)
            ->assertSet('informe.turnos_prestados', 1)
            ->assertSet('informe.plazas_requeridas', 1)
            ->assertSet('informe.profesionales', 1)
            ->assertSet('informe.horas_planificadas', 8.00)
            ->assertSet('informe.horas_realizadas', 7.50)
            ->assertSet('informe.horas_facturables', 7.50)
            ->assertSet('informe.importe_facturable', 168.75)
            ->assertSet('informe.facturacion_incompleta', false)
            ->assertCount('informe.detalle', 1)
            ->assertSee('Detalle de servicios prestados')
            ->assertSee('15/11/2026')
            ->assertSee('Piscina Municipal')
            ->assertSee('Socorrismo')
            ->assertSee('Socorrista')
            ->assertSee('Empleado Prueba')
            ->assertSee('22,50 €/h')
            ->assertSee('168,75 €')
            ->assertDontSee('12345678Z')
            ->assertSee('id="svc-tabla-detalle"', false)
            ->assertSee('<thead', false)
            ->assertSee('<tbody', false)
            ->assertSee('Fecha')
            ->assertSee('Instalación')
            ->assertSee('Actividad')
            ->assertSee('Profesionales')
            ->assertSee('Estado')
            ->assertSee('Modalidad de facturación')
            ->assertSee('Horas reales validadas')
            ->assertSee('Resumen por instalación y actividad')
            ->assertSee('id="svc-tabla-resumen"', false)
            ->assertSet('informe.resumen.0.instalacion', 'Piscina Municipal')
            ->assertSet('informe.resumen.0.actividad', 'Socorrismo')
            ->assertSet('informe.resumen.0.turnos_planificados', 1)
            ->assertSet('informe.resumen.0.horas_planificadas', 8.00)
            ->assertSet('informe.resumen.0.horas_realizadas', 7.50)
            ->assertSet('informe.resumen.0.horas_facturables', 7.50)
            ->assertSet('informe.resumen.0.importe_facturable', 168.75)
            ->assertSet('informe.resumen.0.facturacion_incompleta', false)
            ->assertSee('Ver detalle del turno')
            ->assertSee('Inicio real')
            ->assertSee('Fin real')
            ->assertSee('Descanso')
            ->assertSee('Estado del registro')
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('Validado')
            ->assertSee('Facturación completa')
            ->assertSeeHtml('id="svc-estado-operativo-')
            ->assertSeeHtml('id="svc-estado-facturacion-');
    }

    public function test_no_se_puede_manipular_el_informe_desde_el_navegador(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $componente = Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class);

        $this->expectException(
            \Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class
        );

        $componente->set('informe', [
            'importe_facturable' => 999999.99,
            'horas_facturables' => 9999,
            'facturacion_incompleta' => false,
        ]);
    }

    public function test_el_informe_se_invalida_al_modificar_cualquier_filtro(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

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

        $componente = Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30');

        $cambios = [
            'instalacionId' => $instalacion->id,
            'actividadId' => $actividad->id,
            'fechaDesde' => '2026-11-02',
            'fechaHasta' => '2026-11-29',
            'proyectoId' => null,
        ];

        foreach ($cambios as $propiedad => $valor) {
            $componente
                ->call('generarInforme')
                ->assertHasNoErrors();

            $this->assertIsArray($componente->get('informe'));

            $componente
                ->set($propiedad, $valor)
                ->assertSet('informe', null);
        }
    }

    public function test_el_informe_muestra_los_indicadores_de_servicios_prestados(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertDontSee('Resumen de servicios prestados')
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->assertSee('Resumen de servicios prestados')
            ->assertSee('Turnos planificados')
            ->assertSee('Turnos prestados')
            ->assertSee('Plazas requeridas')
            ->assertSee('Profesionales')
            ->assertSee('Horas planificadas')
            ->assertSee('Horas realizadas')
            ->assertSee('Horas facturables')
            ->assertSee('Importe facturable')
            ->assertSee('0,00 €');
    }

    public function test_el_informe_advierte_cuando_la_facturacion_esta_incompleta(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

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
            'fecha' => '2026-11-15',
            'hora_inicio' => '2026-11-15 10:00:00',
            'hora_fin' => '2026-11-15 18:00:00',
            'plazas_necesarias' => 1,
            'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertDontSee('Facturación incompleta')
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->assertSet('informe.facturacion_incompleta', true)
            ->assertSee('Facturación incompleta')
            ->assertSee('El importe facturable es provisional.')
            ->assertSee('Sin tarifa')
            ->assertSee('No hay profesionales asignados.');
    }

    public function test_la_ruta_de_informes_svc_respeta_los_permisos(): void
    {
        $permisos = [
            Role::SUPERADMIN => 200,
            Role::ADMIN => 200,
            Role::ACCOUNTANT => 200,
            Role::RRHH => 200,
            Role::PLANNER => 403,
            Role::COORDINATOR => 403,
            Role::EMPLOYEE => 403,
        ];

        foreach ($permisos as $rol => $estadoEsperado) {
            $usuario = $this->crearUsuarioConRol($rol);

            $this->actingAs($usuario)
                ->get(route('economia.informes-svc'))
                ->assertStatus($estadoEsperado);
        }
    }

    public function test_el_menu_muestra_informes_svc_solo_a_los_roles_autorizados(): void
    {
        $permisos = [
            Role::SUPERADMIN => true,
            Role::ADMIN => true,
            Role::ACCOUNTANT => true,
            Role::RRHH => true,
            Role::PLANNER => false,
            Role::COORDINATOR => false,
            Role::EMPLOYEE => false,
        ];

        $enlace = 'href="' . route('economia.informes-svc') . '"';

        foreach ($permisos as $rol => $permitido) {
            $usuario = $this->crearUsuarioConRol($rol);

            $respuesta = $this->actingAs($usuario)
                ->get(route('dashboard'))
                ->assertStatus(200);

            if ($permitido) {
                $respuesta->assertSee($enlace, false);
            } else {
                $respuesta->assertDontSee($enlace, false);
            }
        }
    }
    public function test_el_resumen_agrupa_correctamente_varios_servicios(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacionA = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal',
        ]);

        $instalacionB = \App\Models\Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Polideportivo Municipal',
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

        $servicios = [
            [$instalacionA->id, '2026-11-15'],
            [$instalacionA->id, '2026-11-16'],
            [$instalacionB->id, '2026-11-17'],
        ];

        foreach ($servicios as [$instalacionId, $fecha]) {
            \App\Models\Turno::create([
                'proyecto_id' => $proyecto->id,
                'instalacion_id' => $instalacionId,
                'actividad_id' => $actividad->id,
                'categoria_id' => $categoria->id,
                'fecha' => $fecha,
                'hora_inicio' => $fecha . ' 10:00:00',
                'hora_fin' => $fecha . ' 18:00:00',
                'plazas_necesarias' => 1,
                'estado' => \App\Models\Turno::ESTADO_PUBLICADO,
            ]);
        }

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->assertCount('informe.resumen', 2)
            ->assertCount('informe.detalle', 3)

            ->assertSet('informe.resumen.0.instalacion_id', $instalacionA->id)
            ->assertSet('informe.resumen.0.turnos_planificados', 2)
            ->assertSet('informe.resumen.0.plazas_requeridas', 2)
            ->assertSet('informe.resumen.0.horas_planificadas', 16.00)
            ->assertSet('informe.resumen.0.facturacion_incompleta', true)

            ->assertSet('informe.resumen.1.instalacion_id', $instalacionB->id)
            ->assertSet('informe.resumen.1.turnos_planificados', 1)
            ->assertSet('informe.resumen.1.plazas_requeridas', 1)
            ->assertSet('informe.resumen.1.horas_planificadas', 8.00)
            ->assertSet('informe.resumen.1.facturacion_incompleta', true)

            ->assertSet('informe.turnos_planificados', 3)
            ->assertSet('informe.horas_planificadas', 24.00);
    }
    public function test_el_informe_utiliza_una_presentacion_compacta(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertSee('id="svc-filtros-compactos"', false)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->assertSee('id="svc-indicadores-compactos"', false)
            ->assertSee('Resumen de servicios prestados')
            ->assertSee('Resumen por instalación y actividad')
            ->assertSee('Detalle de servicios prestados')
            ->assertDontSee('Generación de informes de servicios prestados');
    }

    public function test_el_detalle_de_servicios_se_pagina_sin_alterar_los_totales(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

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

        for ($dia = 1; $dia <= 30; $dia++) {
            $fecha = sprintf('2026-11-%02d', $dia);

            \App\Models\Turno::create([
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
        }

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()

            ->assertSet('porPagina', 25)
            ->assertSet('informe.turnos_planificados', 30)
            ->assertSet('informe.horas_planificadas', 240.00)
            ->assertSet('informe.resumen.0.turnos_planificados', 30)
            ->assertCount('informe.detalle', 25)
            ->assertSet('informe.detalle.0.fecha', '2026-11-01')

            ->call('siguientePagina')
            ->assertCount('informe.detalle', 5)
            ->assertSet('informe.detalle.0.fecha', '2026-11-26')
            ->assertSet('informe.turnos_planificados', 30)
            ->assertSet('informe.horas_planificadas', 240.00)

            ->call('paginaAnterior')
            ->assertCount('informe.detalle', 25)
            ->assertSet('informe.detalle.0.fecha', '2026-11-01')

            ->assertSee('id="svc-paginacion"', false)
            ->assertSee('wire:model.live.number="porPagina"', false)
            ->assertSee('wire:click="paginaAnterior"', false)
            ->assertSee('wire:click="siguientePagina"', false)
            ->assertSee('Mostrando 1–25 de 30 servicios')
            ->assertSee('Página 1 de 2')

            ->call('siguientePagina')
            ->assertSee('Mostrando 26–30 de 30 servicios')
            ->assertSee('Página 2 de 2')

            ->set('porPagina', 50)
            ->assertSet('paginaActual', 1)
            ->assertSet('totalPaginas', 1)
            ->assertCount('informe.detalle', 30)
            ->assertSee('Mostrando 1–30 de 30 servicios')

            ->set('porPagina', 100)
            ->assertCount('informe.detalle', 30)

            ->set('porPagina', 500)
            ->assertSet('porPagina', 25)
            ->assertCount('informe.detalle', 25)

            // Ordenación inicial.
            ->assertSet('ordenCampo', 'fecha')
            ->assertSet('ordenDireccion', 'asc')
            ->assertSee('id="svc-orden-fecha"', false)
            ->assertSee('id="svc-orden-instalacion"', false)
            ->assertSee('id="svc-orden-actividad"', false)
            ->assertSee('id="svc-orden-horas_planificadas"', false)
            ->assertSee('id="svc-orden-horas_realizadas"', false)
            ->assertSee('id="svc-orden-horas_facturables"', false)
            ->assertSee('id="svc-orden-importe_facturable"', false)
            ->assertSee('aria-sort="ascending"', false)

            // Invertir el orden cronológico.
            ->call('ordenarPor', 'fecha')
            ->assertSet('ordenDireccion', 'desc')
            ->assertSee('aria-sort="descending"', false)
            ->assertSet('paginaActual', 1)
            ->assertSet('informe.detalle.0.fecha', '2026-11-30')

            // Verificar que se ordena antes de paginar.
            ->call('siguientePagina')
            ->assertSet('informe.detalle.0.fecha', '2026-11-05')

            // Volver al orden ascendente.
            ->call('ordenarPor', 'fecha')
            ->assertSet('ordenDireccion', 'asc')
            ->assertSet('paginaActual', 1)
            ->assertSet('informe.detalle.0.fecha', '2026-11-01')

            // Cambiar la columna de ordenación.
            ->call('ordenarPor', 'horas_planificadas')
            ->assertSet('ordenCampo', 'horas_planificadas')
            ->assertSet('ordenDireccion', 'asc')

            // Rechazar columnas no autorizadas.
            ->call('ordenarPor', 'campo_invalido')
            ->assertSet('ordenCampo', 'horas_planificadas')

            // Conservar los totales globales.
            ->assertSet('informe.turnos_planificados', 30)
            ->assertSet('informe.horas_planificadas', 240.00);
    }

    public function test_la_paginacion_reutiliza_el_informe_calculado(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $detalle = array_map(
            fn(int $numero) => [
                'turno_id' => $numero,
                'fecha' => '2026-11-15',
                'instalacion' => 'Piscina Municipal',
                'actividad' => 'Socorrismo',
                'categoria' => 'Socorrista',
                'plazas_requeridas' => 1,
                'horas_planificadas' => 8.00,
                'horas_realizadas' => 8.00,
                'horas_facturables' => 8.00,
                'precio_hora' => 24.00,
                'importe_facturable' => 192.00,
                'modalidad' => 'horas_reales',
                'facturacion_incompleta' => false,
                'profesionales' => [],
            ],
            range(1, 30)
        );

        $informe = [
            'turnos_planificados' => 30,
            'turnos_prestados' => 30,
            'plazas_requeridas' => 30,
            'profesionales' => 1,
            'horas_planificadas' => 240.00,
            'horas_realizadas' => 240.00,
            'horas_facturables' => 240.00,
            'importe_facturable' => 5760.00,
            'facturacion_incompleta' => false,
            'resumen' => [],
            'detalle' => $detalle,
        ];

        $this->mock(
            \App\Services\ServiceReportService::class,
            function ($mock) use ($informe) {
                $mock->shouldReceive('obtenerInformeServicios')
                    ->once()
                    ->andReturn($informe);
            }
        );

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->assertCount('informe.detalle', 25)

            ->call('siguientePagina')
            ->assertCount('informe.detalle', 5)
            ->assertSet('informe.detalle.0.turno_id', 26)

            ->call('paginaAnterior')
            ->assertCount('informe.detalle', 25)

            ->set('porPagina', 50)
            ->assertCount('informe.detalle', 30)
            ->assertSet('informe.importe_facturable', 5760.00)

            ->set('porPagina', 25)
            ->assertSet('totalPaginas', 2)

            ->tap(function () {
                $this->travel(6)->minutes();
            })

            ->call('siguientePagina')
            ->assertSet('informe', null)
            ->assertSet('informeCacheId', null)
            ->assertSet('paginaActual', 1)
            ->assertSet('totalServicios', 0)
            ->assertSet('totalPaginas', 1)
            ->assertHasErrors(['informe'])
            ->assertSee('id="svc-error-informe"', false)
            ->assertSee('El informe ha caducado. Debes generarlo nuevamente.');
    }

    public function test_la_cache_del_informe_esta_aislada_por_usuario(): void
    {
        $usuarioA = $this->crearUsuarioConRol(Role::ACCOUNTANT);
        $usuarioB = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $componente = Livewire::actingAs($usuarioA)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors();

        $identificador = $componente->get('informeCacheId');

        $this->assertNotNull($identificador);

        $claveA = sprintf(
            'svc:informe:%s:%s',
            $usuarioA->id,
            $identificador
        );

        $claveB = sprintf(
            'svc:informe:%s:%s',
            $usuarioB->id,
            $identificador
        );

        $this->assertTrue(
            \Illuminate\Support\Facades\Cache::has($claveA)
        );

        $this->assertFalse(
            \Illuminate\Support\Facades\Cache::has($claveB)
        );

        $this->actingAs($usuarioB);

        $componente
            ->set('porPagina', 50)
            ->assertSet('informe', null)
            ->assertSet('informeCacheId', null)
            ->assertHasErrors(['informe']);

        $this->assertTrue(
            \Illuminate\Support\Facades\Cache::has($claveA)
        );
    }

    public function test_puede_buscar_servicios_sin_alterar_los_totales(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $detalle = array_map(
            fn(int $numero) => [
                'turno_id' => $numero,
                'fecha' => '2026-11-15',
                'instalacion' => $numero <= 25
                    ? 'Piscina Municipal'
                    : 'Polideportivo Municipal',
                'actividad' => $numero <= 25
                    ? 'Socorrismo'
                    : 'Recepción',
                'categoria' => $numero <= 25
                    ? 'Socorrista'
                    : 'Administrativo',
                'plazas_requeridas' => 1,
                'horas_planificadas' => 8.00,
                'horas_realizadas' => 8.00,
                'horas_facturables' => 8.00,
                'precio_hora' => 24.00,
                'importe_facturable' => 192.00,
                'modalidad' => 'horas_reales',
                'facturacion_incompleta' => false,
                'profesionales' => [
                    [
                        'empleado_id' => $numero,
                        'asignacion_id' => $numero,
                        'nombre_completo' => $numero <= 25
                            ? 'Laura García'
                            : 'David Romero',
                        'inicio_real' => '2026-11-15 10:00:00',
                        'fin_real' => '2026-11-15 18:00:00',
                        'descanso_minutos' => 0,
                        'horas_realizadas' => 8.00,
                        'estado_registro' =>
                        \App\Models\RegistroHora::ESTADO_VALIDADO,
                    ],
                ],
            ],
            range(1, 30)
        );

        $informe = [
            'turnos_planificados' => 30,
            'turnos_prestados' => 30,
            'plazas_requeridas' => 30,
            'profesionales' => 30,
            'horas_planificadas' => 240.00,
            'horas_realizadas' => 240.00,
            'horas_facturables' => 240.00,
            'importe_facturable' => 5760.00,
            'facturacion_incompleta' => false,
            'resumen' => [],
            'detalle' => $detalle,
        ];

        $this->mock(
            \App\Services\ServiceReportService::class,
            function ($mock) use ($informe) {
                $mock->shouldReceive('obtenerInformeServicios')
                    ->once()
                    ->andReturn($informe);
            }
        );

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->assertSet('busqueda', '')
            ->assertCount('informe.detalle', 25)
            ->assertSee('id="svc-buscador"', false)
            ->assertSee('wire:model.live.debounce.300ms="busqueda"', false)
            ->assertSee('Buscar profesional, instalación, actividad o categoría')
            ->assertSee('30 de 30 servicios')

            // Buscar por profesional fuera de la primera página.
            ->set('busqueda', 'david')
            ->assertSet('paginaActual', 1)
            ->assertSet('totalServicios', 5)
            ->assertSee('5 de 30 servicios')
            ->assertCount('informe.detalle', 5)
            ->assertSet('informe.detalle.0.turno_id', 26)

            // Buscar por instalación.
            ->set('busqueda', 'piscina')
            ->assertSet('totalServicios', 25)

            // Buscar por actividad.
            ->set('busqueda', 'socorrismo')
            ->assertSet('totalServicios', 25)

            // Buscar por categoría profesional.
            ->set('busqueda', 'administrativo')
            ->assertSet('totalServicios', 5)

            // Buscar sin distinguir mayúsculas ni acentos.
            ->set('busqueda', 'GARCIA')
            ->assertSet('totalServicios', 25)

            // Búsqueda sin coincidencias.
            ->set('busqueda', 'No existe')
            ->assertSet('totalServicios', 0)
            ->assertCount('informe.detalle', 0)
            ->assertSee('No se encontraron coincidencias para la búsqueda.')

            // Recuperar todos los resultados.
            ->set('busqueda', '')
            ->assertSet('totalServicios', 30)
            ->assertSet('totalPaginas', 2)
            ->assertCount('informe.detalle', 25)

            // Los totales globales permanecen intactos.
            ->assertSet('informe.turnos_planificados', 30)
            ->assertSet('informe.horas_planificadas', 240.00)
            ->assertSet('informe.importe_facturable', 5760.00);
    }

    public function test_un_servicio_futuro_no_puede_tener_facturacion_completa(): void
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

        \App\Models\Asignacion::create([
            'turno_id' => $turno->id,
            'empleado_id' => $empleado->id,
            'estado' => \App\Models\Asignacion::ESTADO_ASIGNADO,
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

        $informe = app(\App\Services\ServiceReportService::class)
            ->obtenerInformeServicios(
                $proyecto,
                '2026-12-01',
                '2026-12-31'
            );

        $this->assertEquals(1, $informe['turnos_planificados']);
        $this->assertEquals(0, $informe['turnos_prestados']);
        $this->assertEquals(8.00, $informe['horas_planificadas']);
        $this->assertEquals(0.00, $informe['horas_realizadas']);
        $this->assertEquals(0.00, $informe['horas_facturables']);
        $this->assertEquals(0.00, $informe['importe_facturable']);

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

    public function test_no_se_puede_exportar_un_pdf_sin_generar_previamente_el_informe(): void
    {
        $usuario = $this->crearUsuarioConRol(
            \App\Models\Role::ACCOUNTANT
        );

        \Livewire\Livewire::actingAs($usuario)
            ->test(\App\Livewire\Economics\ServiceReportManager::class)
            ->assertSet('informe', null)
            ->call('exportarPdf')
            ->assertHasErrors(['informe'])
            ->assertNoFileDownloaded();
    }

    public function test_no_se_puede_exportar_un_pdf_si_el_informe_ha_caducado(): void
    {
        $usuario = $this->crearUsuarioConRol(
            \App\Models\Role::ACCOUNTANT
        );

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        \Livewire\Livewire::actingAs($usuario)
            ->test(\App\Livewire\Economics\ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->assertSet('informe.turnos_planificados', 0)
            ->tap(function () {
                $this->travel(6)->minutes();
            })
            ->call('exportarPdf')
            ->assertHasErrors(['informe'])
            ->assertSet('informe', null)
            ->assertSet('informeCacheId', null)
            ->assertNoFileDownloaded();
    }

    public function test_el_gate_de_exportacion_svc_respeta_los_permisos(): void
    {
        $permisos = [
            Role::SUPERADMIN => true,
            Role::ADMIN => true,
            Role::ACCOUNTANT => true,
            Role::RRHH => false,
            Role::PLANNER => false,
            Role::COORDINATOR => false,
            Role::EMPLOYEE => false,
        ];

        foreach ($permisos as $rol => $permitido) {
            $usuario = $this->crearUsuarioConRol($rol);

            $this->assertSame(
                $permitido,
                \Illuminate\Support\Facades\Gate::forUser($usuario)
                    ->allows('exportarInformesSVC'),
                "Permiso de exportación incorrecto para el rol {$rol}"
            );
        }
    }

    public function test_rrhh_no_puede_ejecutar_la_exportacion_pdf(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::RRHH);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertStatus(200)
            ->call('exportarPdf')
            ->assertForbidden();
    }

    public function test_contabilidad_puede_descargar_un_informe_svc_en_pdf(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->call('exportarPdf')
            ->assertHasNoErrors()
            ->assertFileDownloaded(
                'informe-svc-2026-11-01-2026-11-30.pdf'
            );
    }

    public function test_el_pdf_recibe_los_datos_del_informe_svc(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);

        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function ($vista, $datos) use ($proyecto, $cliente) {
                return $vista === 'pdf.informe-svc'
                    && $datos['proyecto']->id === $proyecto->id
                    && $datos['proyecto']->cliente->id === $cliente->id
                    && $datos['fechaDesde'] === '2026-11-01'
                    && $datos['fechaHasta'] === '2026-11-30'
                    && $datos['informe']['turnos_planificados'] === 0
                    && array_key_exists('resumen', $datos['informe'])
                    && array_key_exists('detalle', $datos['informe']);
            })
            ->andReturn($pdf);

        $pdf->shouldReceive('setPaper')
            ->once()
            ->with('a4', 'landscape')
            ->andReturnSelf();

        $pdf->shouldReceive('output')
            ->once()
            ->andReturn('%PDF-1.4');

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->call('exportarPdf')
            ->assertFileDownloaded(
                'informe-svc-2026-11-01-2026-11-30.pdf'
            );
    }

    public function test_el_boton_de_exportacion_pdf_respeta_los_permisos(): void
    {
        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $permisos = [
            Role::SUPERADMIN => true,
            Role::ADMIN => true,
            Role::ACCOUNTANT => true,
            Role::RRHH => false,
        ];

        foreach ($permisos as $rol => $permitido) {
            $usuario = $this->crearUsuarioConRol($rol);

            $componente = Livewire::actingAs($usuario)
                ->test(ServiceReportManager::class)
                ->assertDontSeeHtml('id="svc-exportar-pdf"')
                ->set('proyectoId', $proyecto->id)
                ->set('fechaDesde', '2026-11-01')
                ->set('fechaHasta', '2026-11-30')
                ->call('generarInforme')
                ->assertHasNoErrors();

            if ($permitido) {
                $componente->assertSeeHtml('id="svc-exportar-pdf"');
            } else {
                $componente->assertDontSeeHtml('id="svc-exportar-pdf"');
            }
        }
    }

    public function test_el_pdf_exporta_todos_los_servicios_sin_limitarse_a_la_paginacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $detalle = array_map(
            fn(int $numero) => [
                'turno_id' => $numero,
                'fecha' => '2026-11-15',
                'instalacion' => 'Piscina Municipal',
                'actividad' => 'Socorrismo',
                'categoria' => 'Socorrista',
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
            range(1, 30)
        );

        $informe = [
            'turnos_planificados' => 30,
            'turnos_prestados' => 30,
            'plazas_requeridas' => 30,
            'profesionales' => 1,
            'horas_planificadas' => 240.00,
            'horas_realizadas' => 240.00,
            'horas_facturables' => 240.00,
            'importe_facturable' => 5760.00,
            'facturacion_incompleta' => false,
            'resumen' => [],
            'detalle' => $detalle,
        ];

        $this->mock(
            \App\Services\ServiceReportService::class,
            function ($mock) use ($informe) {
                $mock->shouldReceive('obtenerInformeServicios')
                    ->once()
                    ->andReturn($informe);
            }
        );

        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);

        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function ($vista, $datos) use ($detalle) {
                return $vista === 'pdf.informe-svc'
                    && $datos['informe']['detalle'] === $detalle
                    && $datos['informe']['importe_facturable'] === 5760.00;
            })
            ->andReturn($pdf);

        $pdf->shouldReceive('setPaper')
            ->once()
            ->with('a4', 'landscape')
            ->andReturnSelf();

        $pdf->shouldReceive('output')
            ->once()
            ->andReturn('%PDF-1.4');

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->assertCount('informe.detalle', 25)
            ->call('siguientePagina')
            ->assertCount('informe.detalle', 5)
            ->set('busqueda', 'Sin coincidencias')
            ->assertCount('informe.detalle', 0)
            ->call('exportarPdf')
            ->assertFileDownloaded(
                'informe-svc-2026-11-01-2026-11-30.pdf'
            );
    }

    public function test_no_se_puede_exportar_excel_sin_generar_el_informe(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertSet('informe', null)
            ->call('exportarExcel')
            ->assertHasErrors(['informe'])
            ->assertNoFileDownloaded();
    }

    public function test_rrhh_no_puede_ejecutar_la_exportacion_excel(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::RRHH);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertStatus(200)
            ->call('exportarExcel')
            ->assertForbidden();
    }

    public function test_no_se_puede_exportar_excel_si_el_informe_ha_caducado(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->tap(function () {
                $this->travel(6)->minutes();
            })
            ->call('exportarExcel')
            ->assertHasErrors(['informe'])
            ->assertSet('informe', null)
            ->assertSet('informeCacheId', null)
            ->assertNoFileDownloaded();
    }

    public function test_contabilidad_puede_descargar_un_informe_svc_en_excel(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->call('exportarExcel')
            ->assertHasNoErrors()
            ->assertFileDownloaded(
                'informe-svc-2026-11-01-2026-11-30.xlsx'
            );
    }

    public function test_la_exportacion_excel_utiliza_el_servicio_de_generacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        $this->mock(
            \App\Services\ServiceReportExcelService::class,
            function ($mock) use ($libro) {
                $mock->shouldReceive('generarLibro')
                    ->once()
                    ->withArgs(function (
                        $informe,
                        $cliente,
                        $proyecto,
                        $desde,
                        $hasta
                    ) {
                        return $cliente === 'Ayuntamiento de Pruebas'
                            && $proyecto === 'Contrato de pruebas'
                            && $desde === '2026-11-01'
                            && $hasta === '2026-11-30'
                            && $informe['turnos_planificados'] === 0
                            && array_key_exists('resumen', $informe)
                            && array_key_exists('detalle', $informe);
                    })
                    ->andReturn($libro);
            }
        );

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->call('exportarExcel')
            ->assertHasNoErrors()
            ->assertFileDownloaded(
                'informe-svc-2026-11-01-2026-11-30.xlsx'
            );
    }

    public function test_el_excel_exporta_todos_los_servicios_sin_limitarse_a_la_paginacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        $detalle = array_map(
            fn(int $numero) => [
                'turno_id' => $numero,
                'fecha' => '2026-11-15',
                'instalacion' => 'Piscina Municipal',
                'actividad' => 'Socorrismo',
                'categoria' => 'Socorrista',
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
            range(1, 30)
        );

        $informe = [
            'turnos_planificados' => 30,
            'turnos_prestados' => 30,
            'plazas_requeridas' => 30,
            'profesionales' => 1,
            'horas_planificadas' => 240.00,
            'horas_realizadas' => 240.00,
            'horas_facturables' => 240.00,
            'importe_facturable' => 5760.00,
            'facturacion_incompleta' => false,
            'resumen' => [],
            'detalle' => $detalle,
        ];

        $this->mock(
            \App\Services\ServiceReportService::class,
            function ($mock) use ($informe) {
                $mock->shouldReceive('obtenerInformeServicios')
                    ->once()
                    ->andReturn($informe);
            }
        );

        $servicioExcel = new \App\Services\ServiceReportExcelService();

        $this->mock(
            \App\Services\ServiceReportExcelService::class,
            function ($mock) use ($informe, $servicioExcel) {
                $mock->shouldReceive('generarLibro')
                    ->once()
                    ->with(
                        $informe,
                        'Ayuntamiento de Pruebas',
                        'Contrato de pruebas',
                        '2026-11-01',
                        '2026-11-30'
                    )
                    ->andReturnUsing(function (...$argumentos) use ($servicioExcel) {
                        $libro = $servicioExcel->generarLibro(...$argumentos);

                        $hoja = $libro->getSheetByName('Detalle de servicios');

                        $this->assertSame(
                            34,
                            $hoja->getHighestDataRow()
                        );

                        $this->assertEquals(
                            192.00,
                            $hoja->getCell('K34')->getValue()
                        );

                        $this->assertSame(
                            'A4:M34',
                            $hoja->getAutoFilter()->getRange()
                        );

                        $this->assertEquals(
                            5760.00,
                            $libro->getSheetByName('Resumen')
                                ->getCell('B17')->getValue()
                        );

                        $libro->setActiveSheetIndex(0);

                        return $libro;
                    });
            }
        );

        Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors()
            ->assertCount('informe.detalle', 25)
            ->call('siguientePagina')
            ->assertCount('informe.detalle', 5)
            ->set('busqueda', 'Sin coincidencias')
            ->assertCount('informe.detalle', 0)
            ->call('exportarExcel')
            ->assertHasNoErrors()
            ->assertFileDownloaded(
                'informe-svc-2026-11-01-2026-11-30.xlsx'
            );
    }

    public function test_el_boton_de_exportacion_excel_respeta_los_permisos(): void
{
    $cliente = \App\Models\Cliente::create([
        'razon_social' => 'Ayuntamiento de Pruebas',
    ]);

    $proyecto = \App\Models\Proyecto::create([
        'cliente_id' => $cliente->id,
        'nombre' => 'Contrato de pruebas',
        'fecha_inicio' => '2026-01-01',
    ]);

    $permisos = [
        Role::SUPERADMIN => true,
        Role::ADMIN => true,
        Role::ACCOUNTANT => true,
        Role::RRHH => false,
    ];

    foreach ($permisos as $rol => $permitido) {
        $usuario = $this->crearUsuarioConRol($rol);

        $componente = Livewire::actingAs($usuario)
            ->test(ServiceReportManager::class)
            ->assertDontSeeHtml('id="svc-exportar-excel"')
            ->set('proyectoId', $proyecto->id)
            ->set('fechaDesde', '2026-11-01')
            ->set('fechaHasta', '2026-11-30')
            ->call('generarInforme')
            ->assertHasNoErrors();

        if ($permitido) {
            $componente->assertSeeHtml('id="svc-exportar-excel"');
        } else {
            $componente->assertDontSeeHtml('id="svc-exportar-excel"');
        }
    }
}

public function test_el_menu_economico_selecciona_exclusivamente_la_ruta_activa(): void
{
    $usuario = $this->crearUsuarioConRol(Role::ADMIN);

    $rutas = [
        'economia.informes',
        'economia.informes-svc',
    ];

    foreach ($rutas as $rutaActiva) {
        $respuesta = $this->actingAs($usuario)
            ->get(route($rutaActiva))
            ->assertOk();

        $documento = new \DOMDocument();

        @$documento->loadHTML($respuesta->getContent());

        $xpath = new \DOMXPath($documento);

        foreach ($rutas as $rutaMenu) {
            $enlaces = $xpath->query(
                '//a[@href="' . route($rutaMenu) . '"]'
            );

            $this->assertGreaterThan(0, $enlaces->length);

            $clases = $enlaces->item(0)->getAttribute('class');

            $seleccionado = str_contains(
                $clases,
                'border-indigo-500/20'
            );

            $this->assertSame(
                $rutaActiva === $rutaMenu,
                $seleccionado,
                "Selección incorrecta de {$rutaMenu} en {$rutaActiva}"
            );
        }
    }
}
}
