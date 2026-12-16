<?php

namespace Tests\Feature;

use App\Livewire\Economics\ServiceRateManager;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceRateManagerTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuarioConRol(string $rol): User
    {
        $role = Role::firstOrCreate(
            ['name' => $rol],
            ['display_name' => $rol]
        );

        $usuario = User::factory()->create();

        $usuario->roles()->attach($role->id);

        return $usuario;
    }

    public function test_contabilidad_puede_acceder_al_gestor_de_tarifas(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        Livewire::actingAs($usuario)
            ->test(ServiceRateManager::class)
            ->assertOk();
    }

    public function test_rrhh_puede_acceder_al_gestor_de_tarifas(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::RRHH);

        Livewire::actingAs($usuario)
            ->test(ServiceRateManager::class)
            ->assertOk();
    }

    public function test_empleado_no_puede_acceder_al_gestor_de_tarifas(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::EMPLOYEE);

        Livewire::actingAs($usuario)
            ->test(ServiceRateManager::class)
            ->assertForbidden();
    }
    public function test_contabilidad_puede_visualizar_y_eliminar_tarifas_rrhh_solo_visualiza(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos municipales',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo acuático',
            'activo' => true,
        ]);

        $tarifa = \App\Models\TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceRateManager::class)
            ->assertOk()
            ->assertSee('Servicios deportivos municipales')
            ->assertSee('Socorrismo acuático')
            ->assertSee('22,50')
            ->assertSee('Horas reales');

        Livewire::actingAs($this->crearUsuarioConRol(Role::RRHH))
            ->test(ServiceRateManager::class)
            ->assertDontSee('Eliminar')
            ->call('eliminar', $tarifa->id)
            ->assertForbidden();

        $this->assertModelExists($tarifa);

        Livewire::actingAs($usuario)
            ->test(ServiceRateManager::class)
            ->assertSee('Eliminar')
            ->call('eliminar', $tarifa->id)
            ->assertHasNoErrors();

        $this->assertModelMissing($tarifa);
    }
    public function test_puede_filtrar_tarifas_por_proyecto(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyectoA = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de verano',
            'fecha_inicio' => '2026-01-01',
        ]);

        $proyectoB = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Contrato de invierno',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $datosTarifa = [
            'actividad_id' => $actividad->id,
            'modalidad' => \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ];

        \App\Models\TarifaFacturacion::create(array_merge(
            $datosTarifa,
            [
                'proyecto_id' => $proyectoA->id,
                'precio_hora' => 22.50,
            ]
        ));

        \App\Models\TarifaFacturacion::create(array_merge(
            $datosTarifa,
            [
                'proyecto_id' => $proyectoB->id,
                'precio_hora' => 35.75,
            ]
        ));

        Livewire::actingAs($usuario)
            ->test(ServiceRateManager::class)
            ->assertSee('22,50')
            ->assertSee('35,75')

            ->set('proyectoFiltro', $proyectoA->id)
            ->assertSee('22,50')
            ->assertDontSee('35,75')

            ->set('proyectoFiltro', $proyectoB->id)
            ->assertSee('35,75')
            ->assertDontSee('22,50')

            ->set('proyectoFiltro', null)
            ->assertSee('22,50')
            ->assertSee('35,75');
    }
    public function test_puede_filtrar_tarifas_por_actividad(): void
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

        $actividadA = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $actividadB = \App\Models\Actividad::create([
            'nombre' => 'Natación',
            'activo' => true,
        ]);

        $datosTarifa = [
            'proyecto_id' => $proyecto->id,
            'modalidad' => \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ];

        \App\Models\TarifaFacturacion::create(array_merge(
            $datosTarifa,
            [
                'actividad_id' => $actividadA->id,
                'precio_hora' => 22.50,
            ]
        ));

        \App\Models\TarifaFacturacion::create(array_merge(
            $datosTarifa,
            [
                'actividad_id' => $actividadB->id,
                'precio_hora' => 27.75,
            ]
        ));

        Livewire::actingAs($usuario)
            ->test(ServiceRateManager::class)
            ->assertSee('22,50')
            ->assertSee('27,75')

            ->set('actividadFiltro', $actividadA->id)
            ->assertSee('22,50')
            ->assertDontSee('27,75')

            ->set('actividadFiltro', $actividadB->id)
            ->assertSee('27,75')
            ->assertDontSee('22,50')

            ->set('actividadFiltro', null)
            ->assertSee('22,50')
            ->assertSee('27,75');
    }
    public function test_contabilidad_puede_crear_una_tarifa_de_facturacion(): void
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

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceRateManager::class)
            ->call('abrirModalCrear')
            ->assertSet('modalOpen', true)
            ->set('proyecto_id', $proyecto->id)
            ->set('actividad_id', $actividad->id)
            ->set('precio_hora', 22.50)
            ->set(
                'modalidad',
                \App\Models\TarifaFacturacion::MODALIDAD_HORAS_REALES
            )
            ->set('fecha_inicio', '2026-01-01')
            ->set('fecha_fin', '')
            ->set('observaciones', 'Tarifa contractual de socorrismo')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('modalOpen', false)
            ->assertSee('22,50');

        $this->assertDatabaseHas('tarifas_facturacion', [
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => 'horas_reales',
            'fecha_fin' => null,
            'observaciones' => 'Tarifa contractual de socorrismo',
        ]);

        $tarifa = \App\Models\TarifaFacturacion::query()
            ->where('proyecto_id', $proyecto->id)
            ->where('actividad_id', $actividad->id)
            ->sole();

        $this->assertSame(
            '2026-01-01',
            $tarifa->fecha_inicio->toDateString()
        );
    }

    public function test_rrhh_no_puede_abrir_el_modal_de_creacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::RRHH);

        Livewire::actingAs($usuario)
            ->test(ServiceRateManager::class)
            ->call('abrirModalCrear')
            ->assertForbidden();
    }

    public function test_rrhh_no_puede_crear_tarifas_mediante_llamada_directa(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::RRHH);

        $cliente = \App\Models\Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = \App\Models\Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = \App\Models\Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        Livewire::actingAs($usuario)
            ->test(ServiceRateManager::class)
            ->set('proyecto_id', $proyecto->id)
            ->set('actividad_id', $actividad->id)
            ->set('precio_hora', '99.99')
            ->set('modalidad', 'horas_reales')
            ->set('fecha_inicio', '2026-01-01')
            ->call('guardar')
            ->assertForbidden();

        $this->assertDatabaseCount('tarifas_facturacion', 0);
    }
    public function test_no_se_puede_crear_una_tarifa_sin_campos_obligatorios(): void
{
    $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

    Livewire::actingAs($usuario)
        ->test(ServiceRateManager::class)
        ->call('abrirModalCrear')
        ->set('proyecto_id', null)
        ->set('actividad_id', null)
        ->set('precio_hora', '')
        ->set('modalidad', '')
        ->set('fecha_inicio', '')
        ->call('guardar')
        ->assertHasErrors([
            'proyecto_id' => 'required',
            'actividad_id' => 'required',
            'precio_hora' => 'required',
            'modalidad' => 'required',
            'fecha_inicio' => 'required',
        ])
        ->assertSet('modalOpen', true);

    $this->assertDatabaseCount('tarifas_facturacion', 0);
}
public function test_no_se_puede_crear_una_tarifa_con_importes_o_fechas_invalidas(): void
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

    $actividad = \App\Models\Actividad::create([
        'nombre' => 'Socorrismo',
        'activo' => true,
    ]);

    Livewire::actingAs($usuario)
        ->test(ServiceRateManager::class)
        ->call('abrirModalCrear')
        ->set('proyecto_id', $proyecto->id)
        ->set('actividad_id', $actividad->id)
        ->set('modalidad', 'horas_reales')
        ->set('fecha_inicio', '2026-06-01')

        // No se permiten precios negativos.
        ->set('precio_hora', '-10.00')
        ->call('guardar')
        ->assertHasErrors([
            'precio_hora' => 'min',
        ])

        // No se permiten más de dos decimales.
        ->set('precio_hora', '22.555')
        ->call('guardar')
        ->assertHasErrors([
            'precio_hora' => 'decimal',
        ])

        // No se permite superar la capacidad de la columna.
        ->set('precio_hora', '100000000.00')
        ->call('guardar')
        ->assertHasErrors([
            'precio_hora' => 'max',
        ])

        // No se permiten fechas de vigencia invertidas.
        ->set('precio_hora', '22.50')
        ->set('fecha_fin', '2026-05-31')
        ->call('guardar')
        ->assertHasErrors([
            'fecha_fin' => 'after_or_equal',
        ])

        ->assertSet('modalOpen', true);

    $this->assertDatabaseCount('tarifas_facturacion', 0);
}
public function test_no_se_puede_crear_una_tarifa_con_vigencia_solapada(): void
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

    $actividad = \App\Models\Actividad::create([
        'nombre' => 'Socorrismo',
        'activo' => true,
    ]);

    \App\Models\TarifaFacturacion::create([
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 22.50,
        'modalidad' => 'horas_reales',
        'fecha_inicio' => '2026-01-01',
        'fecha_fin' => '2026-06-30',
    ]);

    Livewire::actingAs($usuario)
        ->test(ServiceRateManager::class)
        ->call('abrirModalCrear')
        ->set('proyecto_id', $proyecto->id)
        ->set('actividad_id', $actividad->id)
        ->set('precio_hora', '25.00')
        ->set('modalidad', 'horas_reales')
        ->set('fecha_inicio', '2026-06-01')
        ->set('fecha_fin', '2026-12-31')
        ->call('guardar')
        ->assertHasErrors(['fecha_inicio'])
        ->assertSet('modalOpen', true);

    $this->assertDatabaseCount('tarifas_facturacion', 1);

    $this->assertDatabaseHas('tarifas_facturacion', [
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 22.50,
    ]);
}
public function test_respeta_los_limites_de_vigencia_de_las_tarifas(): void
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

    $actividad = \App\Models\Actividad::create([
        'nombre' => 'Socorrismo',
        'activo' => true,
    ]);

    \App\Models\TarifaFacturacion::create([
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 22.50,
        'modalidad' => 'horas_reales',
        'fecha_inicio' => '2026-01-01',
        'fecha_fin' => '2026-06-30',
    ]);

    $componente = Livewire::actingAs($usuario)
        ->test(ServiceRateManager::class)
        ->call('abrirModalCrear')
        ->set('proyecto_id', $proyecto->id)
        ->set('actividad_id', $actividad->id)
        ->set('precio_hora', '25.00')
        ->set('modalidad', 'horas_reales')
        ->set('fecha_fin', '');

    // El último día de vigencia todavía está ocupado.
    $componente
        ->set('fecha_inicio', '2026-06-30')
        ->call('guardar')
        ->assertHasErrors(['fecha_inicio'])
        ->assertSet('modalOpen', true);

    $this->assertDatabaseCount('tarifas_facturacion', 1);

    // El día siguiente permite registrar una nueva tarifa.
    $componente
        ->set('fecha_inicio', '2026-07-01')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('modalOpen', false);

    $this->assertDatabaseCount('tarifas_facturacion', 2);

    $tarifaNueva = \App\Models\TarifaFacturacion::query()
        ->where('proyecto_id', $proyecto->id)
        ->where('actividad_id', $actividad->id)
        ->orderByDesc('fecha_inicio')
        ->firstOrFail();

    $this->assertSame(
        '2026-07-01',
        $tarifaNueva->fecha_inicio->toDateString()
    );

    $this->assertNull($tarifaNueva->fecha_fin);

    // La nueva tarifa sin vencimiento bloquea períodos posteriores.
    $componente
        ->call('abrirModalCrear')
        ->set('proyecto_id', $proyecto->id)
        ->set('actividad_id', $actividad->id)
        ->set('precio_hora', '30.00')
        ->set('modalidad', 'horas_reales')
        ->set('fecha_inicio', '2027-01-01')
        ->set('fecha_fin', '')
        ->call('guardar')
        ->assertHasErrors(['fecha_inicio'])
        ->assertSet('modalOpen', true);

    $this->assertDatabaseCount('tarifas_facturacion', 2);
}
public function test_contabilidad_puede_editar_una_tarifa_existente(): void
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

    $actividad = \App\Models\Actividad::create([
        'nombre' => 'Socorrismo',
        'activo' => true,
    ]);

    $tarifa = \App\Models\TarifaFacturacion::create([
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 22.50,
        'modalidad' => 'horas_reales',
        'fecha_inicio' => '2027-01-01',
        'fecha_fin' => null,
        'observaciones' => 'Tarifa inicial',
    ]);

    Livewire::actingAs($usuario)
        ->test(ServiceRateManager::class)
        ->call('abrirModalEditar', $tarifa->id)

        ->assertSet('modalOpen', true)
        ->assertSet('tarifaId', $tarifa->id)
        ->assertSet('proyecto_id', $proyecto->id)
        ->assertSet('actividad_id', $actividad->id)
        ->assertSet('precio_hora', '22.50')
        ->assertSet('modalidad', 'horas_reales')
        ->assertSet('fecha_inicio', '2027-01-01')
        ->assertSet('fecha_fin', '')
        ->assertSet('observaciones', 'Tarifa inicial')

        ->set('precio_hora', '25.75')
        ->set('observaciones', 'Tarifa contractual actualizada')
        ->call('guardar')

        ->assertHasNoErrors()
        ->assertSet('modalOpen', false)
        ->assertSee('25,75');

    $this->assertDatabaseCount('tarifas_facturacion', 1);

    $this->assertDatabaseHas('tarifas_facturacion', [
        'id' => $tarifa->id,
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 25.75,
        'modalidad' => 'horas_reales',
        'observaciones' => 'Tarifa contractual actualizada',
    ]);
}
public function test_rrhh_no_puede_editar_tarifas_de_facturacion(): void
{
    $usuario = $this->crearUsuarioConRol(Role::RRHH);

    $cliente = \App\Models\Cliente::create([
        'razon_social' => 'Ayuntamiento de Pruebas',
    ]);

    $proyecto = \App\Models\Proyecto::create([
        'cliente_id' => $cliente->id,
        'nombre' => 'Servicios deportivos',
        'fecha_inicio' => '2026-01-01',
    ]);

    $actividad = \App\Models\Actividad::create([
        'nombre' => 'Socorrismo',
        'activo' => true,
    ]);

    $tarifa = \App\Models\TarifaFacturacion::create([
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 22.50,
        'modalidad' => 'horas_reales',
        'fecha_inicio' => '2027-01-01',
        'fecha_fin' => null,
        'observaciones' => 'Tarifa original',
    ]);

    Livewire::actingAs($usuario)
        ->test(ServiceRateManager::class)
        ->call('abrirModalEditar', $tarifa->id)
        ->assertForbidden();

    $this->assertDatabaseCount('tarifas_facturacion', 1);

    $this->assertDatabaseHas('tarifas_facturacion', [
        'id' => $tarifa->id,
        'precio_hora' => 22.50,
        'observaciones' => 'Tarifa original',
    ]);
}
public function test_no_se_puede_manipular_el_identificador_de_edicion(): void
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

    $actividad = \App\Models\Actividad::create([
        'nombre' => 'Socorrismo',
        'activo' => true,
    ]);

    $tarifaA = \App\Models\TarifaFacturacion::create([
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 22.50,
        'modalidad' => 'horas_reales',
        'fecha_inicio' => '2027-01-01',
        'fecha_fin' => '2027-06-30',
    ]);

    $tarifaB = \App\Models\TarifaFacturacion::create([
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 35.00,
        'modalidad' => 'horas_reales',
        'fecha_inicio' => '2027-07-01',
        'fecha_fin' => null,
    ]);

    $componente = Livewire::actingAs($usuario)
        ->test(ServiceRateManager::class)
        ->call('abrirModalEditar', $tarifaA->id)
        ->assertSet('tarifaId', $tarifaA->id);

    try {
        $componente->set('tarifaId', $tarifaB->id);

        $this->fail(
            'No debería permitirse modificar el identificador protegido.'
        );
    } catch (
        \Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException $e
    ) {
        $this->assertStringContainsString(
            'tarifaId',
            $e->getMessage()
        );
    }

    $this->assertDatabaseCount('tarifas_facturacion', 2);

    $this->assertDatabaseHas('tarifas_facturacion', [
        'id' => $tarifaA->id,
        'precio_hora' => 22.50,
    ]);

    $this->assertDatabaseHas('tarifas_facturacion', [
        'id' => $tarifaB->id,
        'precio_hora' => 35.00,
    ]);
}
public function test_no_se_puede_editar_una_tarifa_generando_solapamiento(): void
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

    $actividad = \App\Models\Actividad::create([
        'nombre' => 'Socorrismo',
        'activo' => true,
    ]);

    $tarifaA = \App\Models\TarifaFacturacion::create([
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 22.50,
        'modalidad' => 'horas_reales',
        'fecha_inicio' => '2027-01-01',
        'fecha_fin' => '2027-06-30',
    ]);

    $tarifaB = \App\Models\TarifaFacturacion::create([
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 25.00,
        'modalidad' => 'horas_reales',
        'fecha_inicio' => '2027-07-01',
        'fecha_fin' => null,
    ]);

    Livewire::actingAs($usuario)
        ->test(ServiceRateManager::class)
        ->call('abrirModalEditar', $tarifaA->id)
        ->set('fecha_fin', '2027-07-31')
        ->set('precio_hora', '30.00')
        ->call('guardar')
        ->assertHasErrors(['fecha_inicio'])
        ->assertSet('modalOpen', true)
        ->assertSet('tarifaId', $tarifaA->id);

    $this->assertDatabaseCount('tarifas_facturacion', 2);

    $tarifaA->refresh();
    $tarifaB->refresh();

    $this->assertSame('22.50', $tarifaA->precio_hora);

    $this->assertSame(
        '2027-06-30',
        $tarifaA->fecha_fin->toDateString()
    );

    $this->assertSame('25.00', $tarifaB->precio_hora);

    $this->assertSame(
        '2027-07-01',
        $tarifaB->fecha_inicio->toDateString()
    );

    $this->assertNull($tarifaB->fecha_fin);
}
public function test_las_acciones_visibles_respetan_los_permisos_del_usuario(): void
{
    $contable = $this->crearUsuarioConRol(Role::ACCOUNTANT);
    $rrhh = $this->crearUsuarioConRol(Role::RRHH);

    $cliente = \App\Models\Cliente::create([
        'razon_social' => 'Ayuntamiento de Pruebas',
    ]);

    $proyecto = \App\Models\Proyecto::create([
        'cliente_id' => $cliente->id,
        'nombre' => 'Servicios deportivos',
        'fecha_inicio' => '2026-01-01',
    ]);

    $actividad = \App\Models\Actividad::create([
        'nombre' => 'Socorrismo',
        'activo' => true,
    ]);

    \App\Models\TarifaFacturacion::create([
        'proyecto_id' => $proyecto->id,
        'actividad_id' => $actividad->id,
        'precio_hora' => 22.50,
        'modalidad' => 'horas_reales',
        'fecha_inicio' => '2027-01-01',
        'fecha_fin' => null,
    ]);

    Livewire::actingAs($contable)
        ->test(ServiceRateManager::class)
        ->assertSee('Nueva tarifa')
        ->assertSee('Editar')
        ->assertSee('22,50')
        ->assertSee('Eliminar');

    Livewire::actingAs($rrhh)
        ->test(ServiceRateManager::class)
        ->assertSee('22,50')
        ->assertDontSee('Nueva tarifa')
        ->assertDontSee('Editar')
        ->assertDontSee('Eliminar');
}
public function test_el_modal_de_creacion_muestra_el_formulario_completo(): void
{
    $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

    Livewire::actingAs($usuario)
        ->test(ServiceRateManager::class)

        // El formulario permanece oculto inicialmente.
        ->assertSet('modalOpen', false)
        ->assertDontSee('Crear tarifa de facturación')

        // Apertura del formulario.
        ->call('abrirModalCrear')
        ->assertSet('modalOpen', true)
        ->assertSee('Crear tarifa de facturación')

        // Campos del formulario.
        ->assertSee('wire:model="proyecto_id"', false)
        ->assertSee('wire:model="actividad_id"', false)
        ->assertSee('wire:model="precio_hora"', false)
        ->assertSee('wire:model="modalidad"', false)
        ->assertSee('wire:model="fecha_inicio"', false)
        ->assertSee('wire:model="fecha_fin"', false)
        ->assertSee('wire:model="observaciones"', false)

        // Acciones del formulario.
        ->assertSee('wire:submit="guardar"', false)
        ->assertSee('wire:click="cerrarModal"', false)
        ->assertSee('Guardar')
        ->assertSee('Cancelar')

        // Cancelar sin guardar.
        ->call('cerrarModal')
        ->assertSet('modalOpen', false)
        ->assertDontSee('Crear tarifa de facturación');

    $this->assertDatabaseCount('tarifas_facturacion', 0);
}
public function test_contabilidad_puede_acceder_a_la_ruta_del_gestor_de_tarifas(): void
{
    $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

    $this->actingAs($usuario)
        ->get(route('economia.tarifas-facturacion'))
        ->assertOk()
        ->assertSeeLivewire(ServiceRateManager::class);
}
public function test_el_acceso_por_url_respeta_los_permisos_de_todos_los_roles(): void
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
            ->get(route('economia.tarifas-facturacion'))
            ->assertStatus($estadoEsperado);
    }
}
public function test_el_menu_de_tarifas_de_facturacion_respeta_los_permisos(): void
{
    $contable = $this->crearUsuarioConRol(Role::ACCOUNTANT);
    $rrhh = $this->crearUsuarioConRol(Role::RRHH);
    $empleado = $this->crearUsuarioConRol(Role::EMPLOYEE);

    $enlaceFacturacion = 'href="'
        . route('economia.tarifas-facturacion') . '"';

    $enlaceCostes = 'href="'
        . route('economia.tarifas') . '"';

    $enlaceInformes = 'href="'
        . route('economia.informes') . '"';

    $enlaceMovimientos = 'href="'
        . route('economia.movimientos') . '"';

    // Contabilidad: acceso al módulo económico completo.
    $this->actingAs($contable)
        ->get(route('economia.tarifas-facturacion'))
        ->assertOk()
        ->assertSee($enlaceFacturacion, false)
        ->assertSee($enlaceCostes, false)
        ->assertSee($enlaceInformes, false)
        ->assertSee($enlaceMovimientos, false);

    // RRHH: únicamente tarifas de facturación.
    $this->actingAs($rrhh)
        ->get(route('economia.tarifas-facturacion'))
        ->assertOk()
        ->assertSee($enlaceFacturacion, false)
        ->assertDontSee($enlaceCostes, false)
        ->assertDontSee($enlaceInformes, false)
        ->assertDontSee($enlaceMovimientos, false);

    // Empleado: ningún enlace del módulo económico.
    $this->actingAs($empleado)
        ->get(route('portal.empleado'))
        ->assertOk()
        ->assertDontSee($enlaceFacturacion, false)
        ->assertDontSee($enlaceCostes, false)
        ->assertDontSee($enlaceInformes, false)
        ->assertDontSee($enlaceMovimientos, false);
}
}
