<?php

namespace Tests\Feature;

use App\Livewire\Roster\WeeklyRoster;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use App\Models\Cliente;
use App\Models\Proyecto;
use App\Models\Role;
use App\Services\AutomaticScheduleService;
use App\Models\Instalacion;
use App\Models\Categoria;
use App\Models\Actividad;
use App\Models\Turno;
use Carbon\Carbon;
use App\Models\Asignacion;
use App\Models\Contrato;
use App\Models\Empleado;
use App\Models\RegistroHora;

class WeeklyRosterGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_permite_generar_sin_seleccionar_proyecto(): void
    {
        $usuario = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $usuario->roles()->attach($rol->id);

        $this->actingAs($usuario);

        Livewire::test(WeeklyRoster::class)
            ->set('proyectoId', null)
            ->call('generarAutomaticamente')
            ->assertHasErrors(['proyectoId']);
    }
    public function test_empleado_no_puede_generar_cuadrantes_automaticamente(): void
    {
        $empleado = User::factory()->create();

        $rol = Role::create([
            'name' => Role::EMPLOYEE,
            'display_name' => 'Empleado',
        ]);

        $empleado->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Cliente Test',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Proyecto Test',
            'fecha_inicio' => '2026-01-01',
        ]);

        $this->actingAs($empleado);

        Livewire::test(WeeklyRoster::class)
            ->set('proyectoId', $proyecto->id)
            ->call('generarAutomaticamente')
            ->assertForbidden();
    }
    public function test_administrador_puede_ejecutar_generador_desde_livewire(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Cliente Test',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Proyecto Test',
            'fecha_inicio' => '2026-01-01',
        ]);

        $this->actingAs($administrador);

        // Simulamos el servicio para verificar que Livewire lo llama
        // con el proyecto y las fechas correctas.
        $servicio = \Mockery::mock(AutomaticScheduleService::class);

        $servicio->shouldReceive('generar')
            ->once()
            ->withArgs(function ($proyectoRecibido, $desde, $hasta) use ($proyecto) {
                return $proyectoRecibido instanceof Proyecto
                    && $proyectoRecibido->id === $proyecto->id
                    && $desde === '2026-06-15'
                    && $hasta === '2026-06-21';
            });

        $this->app->instance(AutomaticScheduleService::class, $servicio);

        Livewire::test(WeeklyRoster::class)
            ->set('proyectoId', $proyecto->id)
            ->set('currentDate', '2026-06-17')
            ->set('viewMode', 'weekly')
            ->call('generarAutomaticamente')
            ->assertHasNoErrors();
    }
    public function test_administrador_ve_boton_generacion_automatica(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $this->actingAs($administrador);

        Livewire::test(WeeklyRoster::class)
            ->assertSee('Generar automáticamente');
    }
    public function test_empleado_no_ve_boton_generacion_automatica(): void
    {
        $empleado = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::EMPLOYEE],
            ['display_name' => 'Empleado']
        );

        $empleado->roles()->attach($rol->id);

        $this->actingAs($empleado);

        Livewire::test(WeeklyRoster::class)
            ->assertDontSee('Generar automáticamente');
    }
    public function test_cambiar_cliente_limpia_proyecto_e_instalacion(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $clienteA = Cliente::create([
            'razon_social' => 'Ayuntamiento A',
        ]);

        $clienteB = Cliente::create([
            'razon_social' => 'Ayuntamiento B',
        ]);

        $proyectoA = Proyecto::create([
            'cliente_id' => $clienteA->id,
            'nombre' => 'Campaña A',
            'fecha_inicio' => '2026-01-01',
        ]);

        $instalacionA = Instalacion::create([
            'cliente_id' => $clienteA->id,
            'nombre' => 'Piscina A',
        ]);

        $this->actingAs($administrador);

        Livewire::test(WeeklyRoster::class)
            ->set('clienteId', $clienteA->id)
            ->set('proyectoId', $proyectoA->id)
            ->set('instalacionId', $instalacionA->id)

            // Cambiar al cliente B.
            ->set('clienteId', $clienteB->id)

            // No deben conservarse selecciones incompatibles.
            ->assertSet('proyectoId', null)
            ->assertSet('instalacionId', null);
    }

    public function test_solo_muestra_proyectos_del_cliente_seleccionado(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $clienteA = Cliente::create([
            'razon_social' => 'Ayuntamiento A',
        ]);

        $clienteB = Cliente::create([
            'razon_social' => 'Ayuntamiento B',
        ]);

        Proyecto::create([
            'cliente_id' => $clienteA->id,
            'nombre' => 'Campaña Socorrismo A',
            'fecha_inicio' => '2026-01-01',
        ]);

        Proyecto::create([
            'cliente_id' => $clienteB->id,
            'nombre' => 'Campaña Socorrismo B',
            'fecha_inicio' => '2026-01-01',
        ]);

        $this->actingAs($administrador);

        $componente = Livewire::test(WeeklyRoster::class)
            ->set('clienteId', $clienteA->id);

        $proyectos = $componente->viewData('proyectos');

        $this->assertCount(1, $proyectos);

        $this->assertSame(
            'Campaña Socorrismo A',
            $proyectos->first()->nombre
        );
    }
    public function test_solo_muestra_instalaciones_del_cliente_seleccionado(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $clienteA = Cliente::create([
            'razon_social' => 'Ayuntamiento A',
        ]);

        $clienteB = Cliente::create([
            'razon_social' => 'Ayuntamiento B',
        ]);

        Instalacion::create([
            'cliente_id' => $clienteA->id,
            'nombre' => 'Piscina A',
            'activo' => true,
        ]);

        Instalacion::create([
            'cliente_id' => $clienteB->id,
            'nombre' => 'Piscina B',
            'activo' => true,
        ]);

        $this->actingAs($administrador);

        $componente = Livewire::test(WeeklyRoster::class)
            ->set('clienteId', $clienteA->id);

        $instalaciones = $componente->viewData('instalaciones');

        $this->assertCount(1, $instalaciones);

        $this->assertSame(
            'Piscina A',
            $instalaciones->first()->nombre
        );
    }
    public function test_solo_muestra_instalaciones_asociadas_al_proyecto(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Mairena',
        ]);

        $instalacionA = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Cavaleri',
            'activo' => true,
        ]);

        Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Municipal B',
            'activo' => true,
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Campaña Socorrismo',
            'fecha_inicio' => '2026-01-01',
        ]);

        // Asociamos exclusivamente Cavaleri al proyecto.
        $proyecto->instalaciones()->attach($instalacionA->id);

        $this->actingAs($administrador);

        $componente = Livewire::test(WeeklyRoster::class)
            ->set('clienteId', $cliente->id)
            ->set('proyectoId', $proyecto->id);

        $instalaciones = $componente->viewData('instalaciones');

        $this->assertCount(1, $instalaciones);

        $this->assertSame(
            $instalacionA->id,
            $instalaciones->first()->id
        );
    }
    public function test_no_genera_si_proyecto_no_pertenece_al_cliente(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $clienteA = Cliente::create([
            'razon_social' => 'Ayuntamiento A',
        ]);

        $clienteB = Cliente::create([
            'razon_social' => 'Ayuntamiento B',
        ]);

        $proyectoB = Proyecto::create([
            'cliente_id' => $clienteB->id,
            'nombre' => 'Campaña B',
            'fecha_inicio' => '2026-01-01',
        ]);

        $this->actingAs($administrador);

        // Simulamos el servicio para detectar cualquier ejecución indebida.
        $servicio = \Mockery::mock(
            \App\Services\AutomaticScheduleService::class
        );

        $servicio->shouldNotReceive('generar');

        $this->app->instance(
            \App\Services\AutomaticScheduleService::class,
            $servicio
        );

        Livewire::test(WeeklyRoster::class)
            ->set('clienteId', $clienteA->id)
            ->set('proyectoId', $proyectoB->id)
            ->call('generarAutomaticamente')
            ->assertHasErrors(['proyectoId']);
    }
    public function test_no_genera_si_instalacion_no_pertenece_al_proyecto(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Mairena',
        ]);

        $cavaleri = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Centro Acuático Cavaleri',
            'activo' => true,
        ]);

        $otraPiscina = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Otra Piscina',
            'activo' => true,
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Campaña Socorrismo',
            'fecha_inicio' => '2026-01-01',
        ]);

        // Únicamente Cavaleri pertenece al proyecto.
        $proyecto->instalaciones()->attach($cavaleri->id);

        $this->actingAs($administrador);

        // El servicio no debe ejecutarse.
        $servicio = \Mockery::mock(
            \App\Services\AutomaticScheduleService::class
        );

        $servicio->shouldNotReceive('generar');

        $this->app->instance(
            \App\Services\AutomaticScheduleService::class,
            $servicio
        );

        Livewire::test(WeeklyRoster::class)
            ->set('clienteId', $cliente->id)
            ->set('proyectoId', $proyecto->id)
            ->set('instalacionId', $otraPiscina->id)
            ->call('generarAutomaticamente')
            ->assertHasErrors(['instalacionId']);
    }
    public function test_generador_recibe_instalacion_seleccionada(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Mairena',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Centro Acuático Cavaleri',
            'activo' => true,
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Campaña Socorrismo',
            'fecha_inicio' => '2026-01-01',
        ]);

        $proyecto->instalaciones()->attach($instalacion->id);

        $this->actingAs($administrador);

        $servicio = \Mockery::mock(
            \App\Services\AutomaticScheduleService::class
        );

        $servicio->shouldReceive('generar')
            ->once()
            ->withArgs(function (
                $proyectoRecibido,
                $desde,
                $hasta,
                $instalacionId
            ) use ($proyecto, $instalacion) {
                return $proyectoRecibido->id === $proyecto->id
                    && $desde === '2026-06-15'
                    && $hasta === '2026-06-21'
                    && $instalacionId === $instalacion->id;
            });

        $this->app->instance(
            \App\Services\AutomaticScheduleService::class,
            $servicio
        );

        Livewire::test(WeeklyRoster::class)
            ->set('currentDate', '2026-06-17')
            ->set('clienteId', $cliente->id)
            ->set('proyectoId', $proyecto->id)
            ->set('instalacionId', $instalacion->id)
            ->call('generarAutomaticamente');
    }

    public function test_vista_mensual_permite_abrir_modal_de_turnos(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Mairena',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Centro Acuático Cavaleri',
            'activo' => true,
        ]);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Campaña Socorrismo',
            'fecha_inicio' => '2026-01-01',
        ]);

        $turno = Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-15',
            'hora_inicio' => Carbon::parse('2026-06-15 08:00:00'),
            'hora_fin' => Carbon::parse('2026-06-15 12:00:00'),
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);

        $this->actingAs($administrador);

        Livewire::test(WeeklyRoster::class)
            ->set('viewMode', 'monthly')
            ->set('currentDate', '2026-06-15')
            ->assertSeeHtml('wire:click="abrirModalTurno(' . $turno->id . ')"');
    }

    public function test_empleado_no_puede_asignar_personal_manualmente(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::EMPLOYEE],
            ['display_name' => 'Empleado']
        );

        $usuario = User::factory()->create();
        $usuario->roles()->attach($rol->id);

        Livewire::actingAs($usuario)
            ->test(WeeklyRoster::class)
            ->call('asignarEmpleado')
            ->assertForbidden();

        $this->assertDatabaseCount('asignaciones', 0);
    }
    public function test_empleado_no_puede_desasignar_personal(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::EMPLOYEE],
            ['display_name' => 'Empleado']
        );

        $usuario = User::factory()->create();
        $usuario->roles()->attach($rol->id);

        Livewire::actingAs($usuario)
            ->test(WeeklyRoster::class)
            ->call('desasignarEmpleado', 999999)
            ->assertForbidden();

        $this->assertDatabaseCount('asignaciones', 0);
    }
    public function test_administrador_puede_asignar_personal_manualmente(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $empleado = Empleado::create([
            'nombre' => 'Pedro',
            'apellidos' => 'García',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        // Habilitar al empleado para cubrir turnos de su especialidad.
        $empleado->categoriasHabilitadas()->sync([
            $categoria->id,
        ]);

        Contrato::create([
            'empleado_id' => $empleado->id,
            'tipo_contrato' => 'Indefinido',
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
            'jornada_semanal_horas' => 40,
        ]);

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Mairena',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Centro Acuático Cavaleri',
            'activo' => true,
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Campaña Socorrismo',
            'fecha_inicio' => '2026-01-01',
        ]);

        $turno = Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-15',
            'hora_inicio' => Carbon::parse('2026-06-15 08:00:00'),
            'hora_fin' => Carbon::parse('2026-06-15 12:00:00'),
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);

        Livewire::actingAs($administrador)
            ->test(WeeklyRoster::class)
            ->call('abrirModalTurno', $turno->id)
            ->set('nuevoEmpleadoId', $empleado->id)
            ->call('asignarEmpleado')
            ->assertHasNoErrors();

        // La asignación debe reactivarse conservando su ID.
        $this->assertDatabaseHas('asignaciones', [
            'turno_id' => $turno->id,
            'empleado_id' => $empleado->id,
            'estado' => Asignacion::ESTADO_CONFIRMADO,
        ]);
    }
    public function test_administrador_puede_desasignar_personal(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $empleado = Empleado::create([
            'nombre' => 'Pedro',
            'apellidos' => 'García',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);
        // Habilitar al empleado para cubrir su categoría.
        $empleado->categoriasHabilitadas()->sync([
            $categoria->id,
        ]);

        Contrato::create([
            'empleado_id' => $empleado->id,
            'tipo_contrato' => 'Temporal',
            'fecha_inicio' => '2026-06-01',
            'fecha_fin' => '2026-06-30',
            'jornada_semanal_horas' => 40,
        ]);

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Mairena',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Centro Acuático Cavaleri',
            'activo' => true,
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Campaña Socorrismo',
            'fecha_inicio' => '2026-01-01',
        ]);

        $turno = Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-15',
            'hora_inicio' => Carbon::parse('2026-06-15 08:00:00'),
            'hora_fin' => Carbon::parse('2026-06-15 12:00:00'),
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);

        $asignacion = Asignacion::create([
            'turno_id' => $turno->id,
            'empleado_id' => $empleado->id,
            'estado' => Asignacion::ESTADO_CONFIRMADO,
        ]);

        Livewire::actingAs($administrador)
            ->test(WeeklyRoster::class)
            ->call('abrirModalTurno', $turno->id)
            ->call('desasignarEmpleado', $asignacion->id)
            ->assertHasNoErrors();

        // La asignación debe conservarse como cancelada.
        $this->assertDatabaseHas('asignaciones', [
            'id' => $asignacion->id,
            'turno_id' => $turno->id,
            'empleado_id' => $empleado->id,
            'estado' => Asignacion::ESTADO_CANCELADO,
        ]);

        // El turno sigue publicado.
        $this->assertDatabaseHas('turnos', [
            'id' => $turno->id,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);

        // La plaza vuelve a estar disponible.
        $this->assertSame(1, $turno->fresh()->plazasDisponibles());

        // Reasignar al mismo empleado después de cancelar.
        Livewire::actingAs($administrador)
            ->test(WeeklyRoster::class)
            ->call('abrirModalTurno', $turno->id)
            ->set('nuevoEmpleadoId', $empleado->id)
            ->call('asignarEmpleado')
            ->assertHasNoErrors();

        // La asignación debe volver a estar activa.
        $this->assertDatabaseHas('asignaciones', [
            'id' => $asignacion->id,
            'turno_id' => $turno->id,
            'empleado_id' => $empleado->id,
            'estado' => Asignacion::ESTADO_CONFIRMADO,
        ]);

        // No debe existir más de una asignación para el mismo empleado y turno.
        $this->assertSame(
            1,
            Asignacion::where('turno_id', $turno->id)
                ->where('empleado_id', $empleado->id)
                ->count()
        );
    }
    public function test_planificador_puede_asignar_personal(): void
    {
        $planificador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::PLANNER],
            ['display_name' => 'Planificador']
        );

        $planificador->roles()->attach($rol->id);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $empleado = Empleado::create([
            'nombre' => 'Pedro',
            'apellidos' => 'García',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        // Habilitar al empleado para cubrir el turno.
        $empleado->categoriasHabilitadas()->sync([
            $categoria->id,
        ]);

        Contrato::create([
            'empleado_id' => $empleado->id,
            'tipo_contrato' => 'Indefinido',
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
            'jornada_semanal_horas' => 40,
        ]);

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Mairena',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Centro Acuático Cavaleri',
            'activo' => true,
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Campaña Socorrismo',
            'fecha_inicio' => '2026-01-01',
        ]);

        $turno = Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-15',
            'hora_inicio' => Carbon::parse('2026-06-15 08:00:00'),
            'hora_fin' => Carbon::parse('2026-06-15 12:00:00'),
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);

        Livewire::actingAs($planificador)
            ->test(WeeklyRoster::class)
            ->call('abrirModalTurno', $turno->id)
            ->set('nuevoEmpleadoId', $empleado->id)
            ->call('asignarEmpleado')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('asignaciones', [
            'turno_id' => $turno->id,
            'empleado_id' => $empleado->id,
            'estado' => Asignacion::ESTADO_CONFIRMADO,
        ]);
    }


    public function test_asignacion_manual_exige_confirmacion_si_supera_jornada_semanal(): void
    {
        $administrador = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $administrador->roles()->attach($rol->id);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $empleado = Empleado::create([
            'nombre' => 'Pedro',
            'apellidos' => 'García',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        // Habilitar al empleado para cubrir el turno.
        $empleado->categoriasHabilitadas()->sync([
            $categoria->id,
        ]);

        Contrato::create([
            'empleado_id' => $empleado->id,
            'tipo_contrato' => 'Temporal',
            'fecha_inicio' => '2026-06-01',
            'fecha_fin' => '2026-06-30',
            'jornada_semanal_horas' => 20,
        ]);

        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Mairena',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Centro Acuático Cavaleri',
            'activo' => true,
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Campaña Socorrismo',
            'fecha_inicio' => '2026-01-01',
        ]);

        $datosTurno = [
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ];

        // Lunes: 10 horas asignadas.
        $lunes = Turno::create($datosTurno + [
            'fecha' => '2026-06-15',
            'hora_inicio' => Carbon::parse(
                '2026-06-15 08:00',
                'Europe/Madrid'
            ),
            'hora_fin' => Carbon::parse(
                '2026-06-15 18:00',
                'Europe/Madrid'
            ),
        ]);

        // Martes: 8 horas asignadas.
        $martes = Turno::create($datosTurno + [
            'fecha' => '2026-06-16',
            'hora_inicio' => Carbon::parse(
                '2026-06-16 08:00',
                'Europe/Madrid'
            ),
            'hora_fin' => Carbon::parse(
                '2026-06-16 16:00',
                'Europe/Madrid'
            ),
        ]);

        foreach ([$lunes, $martes] as $turno) {
            Asignacion::create([
                'turno_id' => $turno->id,
                'empleado_id' => $empleado->id,
                'estado' => Asignacion::ESTADO_CONFIRMADO,
            ]);
        }

        // Miércoles: 8 horas adicionales.
        $vacante = Turno::create($datosTurno + [
            'fecha' => '2026-06-17',
            'hora_inicio' => Carbon::parse(
                '2026-06-17 08:00',
                'Europe/Madrid'
            ),
            'hora_fin' => Carbon::parse(
                '2026-06-17 16:00',
                'Europe/Madrid'
            ),
        ]);

        // Simular una asignación anterior que fue cancelada.
        $asignacionCancelada = Asignacion::create([
            'turno_id' => $vacante->id,
            'empleado_id' => $empleado->id,
            'estado' => Asignacion::ESTADO_CANCELADO,
        ]);

        $componente = Livewire::actingAs($administrador)
            ->test(WeeklyRoster::class)
            ->call('abrirModalTurno', $vacante->id)
            ->set('nuevoEmpleadoId', $empleado->id)
            ->call('asignarEmpleado')
            ->assertSet('confirmacionExcesoPendiente', true)
            ->assertSet(
                'advertenciaExceso',
                'Jornada contratada: 20 h. Horas previstas: 26 h. Exceso: 6 h.'
            );

        // Primera pulsación: la asignación debe seguir cancelada.
        $this->assertDatabaseHas('asignaciones', [
            'id' => $asignacionCancelada->id,
            'turno_id' => $vacante->id,
            'empleado_id' => $empleado->id,
            'estado' => Asignacion::ESTADO_CANCELADO,
        ]);

        // El administrador confirma expresamente el exceso.

        // Una confirmación pendiente no debe servir para otro empleado.
        $otroEmpleado = Empleado::create([
            'nombre' => 'Juan',
            'apellidos' => 'Pérez',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        Contrato::create([
            'empleado_id' => $otroEmpleado->id,
            'tipo_contrato' => 'Temporal',
            'fecha_inicio' => '2026-06-01',
            'fecha_fin' => '2026-06-30',
            'jornada_semanal_horas' => 20,
        ]);

        $componente
            ->set('nuevoEmpleadoId', $otroEmpleado->id)
            ->call('confirmarAsignacionConExceso');

        $this->assertDatabaseMissing('asignaciones', [
            'turno_id' => $vacante->id,
            'empleado_id' => $otroEmpleado->id,
        ]);

        // La confirmación anterior quedó invalidada.
        // Seleccionamos nuevamente a Pedro.
        $componente
            ->set('nuevoEmpleadoId', $empleado->id)
            ->call('asignarEmpleado')
            ->assertSet('confirmacionExcesoPendiente', true)
            ->assertSet('empleadoExcesoPendienteId', $empleado->id)
            ->assertSet('turnoExcesoPendienteId', $vacante->id);

        // Otra asignación modifica la jornada después de la advertencia.
        $turnoSimultaneo = Turno::create($datosTurno + [
            'fecha' => '2026-06-18',
            'hora_inicio' => Carbon::parse('2026-06-18 08:00', 'Europe/Madrid'),
            'hora_fin' => Carbon::parse('2026-06-18 12:00', 'Europe/Madrid'),
        ]);

        Asignacion::create([
            'turno_id' => $turnoSimultaneo->id,
            'empleado_id' => $empleado->id,
            'estado' => Asignacion::ESTADO_CONFIRMADO,
        ]);

        // Ahora confirmamos expresamente el exceso de Pedro.
        $componente
            ->call('confirmarAsignacionConExceso')
            ->assertSet('confirmacionExcesoPendiente', true)
            ->assertSet(
                'advertenciaExceso',
                'Jornada contratada: 20 h. Horas previstas: 30 h. Exceso: 10 h.'
            );

        // El exceso cambió: la asignación debe permanecer cancelada.
        $this->assertDatabaseHas('asignaciones', [
            'id' => $asignacionCancelada->id,
            'turno_id' => $vacante->id,
            'empleado_id' => $empleado->id,
            'estado' => Asignacion::ESTADO_CANCELADO,
        ]);

        // El administrador acepta expresamente el nuevo exceso de 10 horas.
        $componente
            ->call('confirmarAsignacionConExceso')
            ->assertSet('confirmacionExcesoPendiente', false);

        $this->assertDatabaseHas('asignaciones', [
            'turno_id' => $vacante->id,
            'empleado_id' => $empleado->id,
            'estado' => Asignacion::ESTADO_CONFIRMADO,
        ]);
    }

    public function test_cuadrante_refleja_sustitucion_solo_al_aprobar_ausencia(): void
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::firstOrCreate(['name' => Role::ADMIN], ['display_name' => 'Administrador'])->id);
        $cliente = Cliente::create(['razon_social' => 'Cliente']);
        $instalacion = Instalacion::create(['cliente_id' => $cliente->id, 'nombre' => 'Piscina']);
        $categoria = Categoria::create(['nombre' => 'Socorrista', 'codigo' => 'SOC']);
        $actividad = Actividad::create(['nombre' => 'Socorrismo']);
        $proyecto = Proyecto::create(['cliente_id' => $cliente->id, 'nombre' => 'Proyecto', 'fecha_inicio' => '2026-01-01']);
        $ausente = Empleado::create(['nombre' => 'Álvaro', 'apellidos' => 'Ausente', 'categoria_id' => $categoria->id, 'activo' => true]);
        $sustituto = Empleado::create(['nombre' => 'David', 'apellidos' => 'Sustituto', 'categoria_id' => $categoria->id, 'activo' => true]);
        $turno = Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-12-19',
            'hora_inicio' => '2026-12-19 12:15:00',
            'hora_fin' => '2026-12-19 20:45:00',
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);
        Asignacion::create(['turno_id' => $turno->id, 'empleado_id' => $ausente->id]);
        $ausencia = \App\Models\Ausencia::create([
            'empleado_id' => $ausente->id,
            'tipo' => 'permiso',
            'fecha_hora_inicio' => '2026-12-19 11:15:00',
            'fecha_hora_fin' => '2026-12-19 19:45:00',
            'estado' => 'pendiente',
        ]);
        $sustitucion = \App\Models\Sustitucion::create(['ausencia_id' => $ausencia->id, 'modalidad_pago' => 'empresa']);
        $tramo = \App\Models\SustitucionTramo::create([
            'sustitucion_id' => $sustitucion->id,
            'empleado_id' => $sustituto->id,
            'inicio' => '2026-12-19 11:15:00',
            'fin' => '2026-12-19 19:45:00',
        ]);

        $this->travelTo(Carbon::parse('2026-12-18 12:00', 'Europe/Madrid'));
        $usuarioEmpleado = User::factory()->create(['employee_id' => $ausente->id]);
        $usuarioEmpleado->roles()->attach(Role::firstOrCreate(['name' => Role::EMPLOYEE], ['display_name' => 'Empleado'])->id);

        $this->assertSame([$ausente->id], $turno->fresh()->personalCuadrante()->pluck('empleado_id')->all());
        Livewire::actingAs($usuarioEmpleado)->test(\App\Livewire\Portal\EmployeePortal::class)
            ->assertDontSee('Sustituido por David Sustituto');

        Livewire::actingAs($admin)->test(\App\Livewire\Rrhh\AbsenceIndex::class)
            ->call('aprobar', $ausencia->id)->assertHasNoErrors();

        $this->assertSame([$sustituto->id], $turno->fresh()->personalCuadrante()->pluck('empleado_id')->all());
        $this->assertSame('cubierto', $turno->fresh()->estadoCoberturaCuadrante());

        Livewire::actingAs($usuarioEmpleado)->test(\App\Livewire\Portal\EmployeePortal::class)
            ->assertSee('Sustituido por David Sustituto · 12:15 – 20:45')
            ->assertSee('Ausencia aprobada')
            ->assertDontSee('Pendiente de finalizar');
        Livewire::actingAs($usuarioEmpleado)->test(\App\Livewire\Dashboard::class)
            ->assertSee('Sustituido por David Sustituto · 12:15 – 20:45');

        Livewire::actingAs($admin)->test(WeeklyRoster::class)
            ->set('currentDate', '2026-12-19')
            ->set('empleadoId', $sustituto->id)
            ->assertSee('Sustituye')
            ->assertSee('12:15 – 20:45')
            ->set('viewMode', 'monthly')
            ->assertSee('David Sustituto · 12:15 – 20:45 (Sustituye)')
            ->call('imprimirCuadrante')->assertFileDownloaded('cuadrante-2026-12-01-2026-12-31.pdf');

        $tramo->update(['fin' => '2026-12-19 15:15:00']);
        $this->assertSame([$sustituto->id, null], $turno->fresh()->personalCuadrante()->pluck('empleado_id')->all());
        $this->assertSame('con_conflicto', $turno->fresh()->estadoCoberturaCuadrante());
        Livewire::actingAs($usuarioEmpleado)->test(\App\Livewire\Portal\EmployeePortal::class)
            ->assertSee('Sustituido por David Sustituto · 12:15 – 16:15')
            ->assertSee('Pendiente de finalizar');
        $this->assertDatabaseCount('asignaciones', 1);
    }

    public function test_cuadrante_semanal_muestra_estado_publicacion_de_cada_turno(): void
    {
        $this->travelTo(Carbon::parse('2026-06-17 12:00:00'));

        $admin = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Cliente Publicación Test',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Instalación Publicación Test',
        ]);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Proyecto Publicación Test',
            'fecha_inicio' => '2026-06-01',
        ]);

        $datosTurno = [
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-17',
            'plazas_necesarias' => 1,
        ];

        $borrador = Turno::create(array_merge($datosTurno, [
            'hora_inicio' => '2026-06-17 10:00:00',
            'hora_fin' => '2026-06-17 14:00:00',
            'estado' => Turno::ESTADO_BORRADOR,
        ]));

        $publicado = Turno::create(array_merge($datosTurno, [
            'hora_inicio' => '2026-06-17 15:00:00',
            'hora_fin' => '2026-06-17 19:00:00',
            'estado' => Turno::ESTADO_PUBLICADO,
        ]));

        Livewire::actingAs($admin)
            ->test(WeeklyRoster::class)
            ->set('currentDate', '2026-06-17')
            ->set('viewMode', 'weekly')
            ->assertSeeHtml('data-testid="estado-turno-' . $borrador->id . '-borrador"')
            ->assertSeeHtml('data-testid="estado-turno-' . $publicado->id . '-publicado"');
    }
    public function test_modal_turno_muestra_estado_de_publicacion(): void
    {
        $this->travelTo(Carbon::parse('2026-06-17 12:00:00'));

        $admin = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Cliente Modal Estado',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Modal Estado',
        ]);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Proyecto Modal Estado',
            'fecha_inicio' => '2026-06-01',
        ]);

        $turno = Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-17',
            'hora_inicio' => '2026-06-17 10:00:00',
            'hora_fin' => '2026-06-17 14:00:00',
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_BORRADOR,
        ]);

        Livewire::actingAs($admin)
            ->test(WeeklyRoster::class)
            ->set('currentDate', '2026-06-17')
            ->call('abrirModalTurno', $turno->id)
            ->assertSet('modalTurnoOpen', true)
            ->assertSeeHtml('data-testid="estado-modal-turno-' . $turno->id . '-borrador"');
    }

    public function test_vista_mensual_muestra_estado_de_publicacion(): void
    {
        $this->travelTo(Carbon::parse('2026-06-17 12:00:00'));

        $admin = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Cliente Mensual',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piscina Mensual',
        ]);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Proyecto Mensual',
            'fecha_inicio' => '2026-06-01',
        ]);

        $turno = Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-17',
            'hora_inicio' => '2026-06-17 10:00:00',
            'hora_fin' => '2026-06-17 14:00:00',
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_BORRADOR,
        ]);

        Livewire::actingAs($admin)
            ->test(WeeklyRoster::class)
            ->set('currentDate', '2026-06-17')
            ->set('viewMode', 'monthly')
            ->assertSeeHtml(
                'data-testid="estado-mensual-turno-' . $turno->id . '-borrador"'
            );
    }
    public function test_empleado_no_puede_abrir_modal_administrativo_de_turno(): void
    {
        $empleado = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::EMPLOYEE],
            ['display_name' => 'Empleado']
        );

        $empleado->roles()->attach($rol->id);

        $this->actingAs($empleado);

        Livewire::test(WeeklyRoster::class)
            ->call('abrirModalTurno', 999999)
            ->assertForbidden();
    }
    public function test_empleado_no_ve_controles_de_asignacion_en_cuadrante_semanal(): void
    {
        $empleado = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::EMPLOYEE],
            ['display_name' => 'Empleado']
        );

        $empleado->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Cliente Test',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Instalación Test',
            'activo' => true,
        ]);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Proyecto Test',
            'fecha_inicio' => '2026-01-01',
        ]);

        $turno = Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-15',
            'hora_inicio' => Carbon::parse('2026-06-15 08:00'),
            'hora_fin' => Carbon::parse('2026-06-15 12:00'),
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);

        $this->actingAs($empleado);

        Livewire::test(WeeklyRoster::class)
            ->set('viewMode', 'weekly')
            ->set('currentDate', '2026-06-15')
            ->assertSee('Instalación Test')
            ->assertSee('Sin cubrir')
            ->assertDontSee('Click para asignar')
            ->assertDontSeeHtml(
                'wire:click="abrirModalTurno(' . $turno->id . ')"'
            );
    }
    public function test_empleado_no_ve_controles_de_asignacion_en_cuadrante_mensual(): void
    {
        $empleado = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::EMPLOYEE],
            ['display_name' => 'Empleado']
        );

        $empleado->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Cliente Test',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Instalación Test Mensual',
            'activo' => true,
        ]);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Proyecto Test',
            'fecha_inicio' => '2026-01-01',
        ]);

        $turno = Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-15',
            'hora_inicio' => Carbon::parse('2026-06-15 08:00'),
            'hora_fin' => Carbon::parse('2026-06-15 12:00'),
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);

        $this->actingAs($empleado);

        Livewire::test(WeeklyRoster::class)
            ->set('viewMode', 'monthly')
            ->set('currentDate', '2026-06-15')
            ->assertSee('Publicado')
            ->assertDontSeeHtml(
                'wire:click="abrirModalTurno(' . $turno->id . ')"'
            );
    }
    public function test_empleado_solo_ve_turnos_publicados_en_cuadrante(): void
    {
        $usuario = User::factory()->create();

        $rol = Role::firstOrCreate(
            ['name' => Role::EMPLOYEE],
            ['display_name' => 'Empleado']
        );

        $usuario->roles()->attach($rol->id);

        $cliente = Cliente::create([
            'razon_social' => 'Cliente Test',
        ]);

        $instalacion = Instalacion::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Instalación Test',
            'activo' => true,
        ]);

        $categoria = Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Proyecto Test',
            'fecha_inicio' => '2026-01-01',
        ]);

        $datosBase = [
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-15',
            'plazas_necesarias' => 1,
        ];

        $publicado = Turno::create(array_merge($datosBase, [
            'hora_inicio' => Carbon::parse('2026-06-15 08:00'),
            'hora_fin' => Carbon::parse('2026-06-15 12:00'),
            'estado' => Turno::ESTADO_PUBLICADO,
        ]));

        $borrador = Turno::create(array_merge($datosBase, [
            'hora_inicio' => Carbon::parse('2026-06-15 16:00'),
            'hora_fin' => Carbon::parse('2026-06-15 20:00'),
            'estado' => Turno::ESTADO_BORRADOR,
        ]));

        $empleado = Empleado::create([
            'nombre' => 'Martín',
            'apellidos' => 'Test',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);
        $usuario->update(['employee_id' => $empleado->id]);

        foreach ([$publicado, $borrador] as $turno) {
            Asignacion::create([
                'turno_id' => $turno->id,
                'empleado_id' => $empleado->id,
                'estado' => Asignacion::ESTADO_CONFIRMADO,
            ]);
        }

        $this->travelTo(Carbon::parse('2026-06-15 07:00', 'Europe/Madrid'));
        $this->actingAs($usuario);

        Livewire::test(\App\Livewire\Dashboard::class)
            ->assertViewHas('misProximosTurnos', fn ($turnos) => $turnos->modelKeys() === [$publicado->id])
            ->assertViewHas('misHorasPendientes', 1);

        Livewire::test(WeeklyRoster::class)
            ->set('viewMode', 'weekly')
            ->set('currentDate', '2026-06-15')
            ->assertSee('08:00-12:00')
            ->assertDontSee('16:00-20:00')
            ->assertDontSee('Borrador');
    }
}
