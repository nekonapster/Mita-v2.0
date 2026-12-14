<?php

namespace Tests\Feature;

use App\Livewire\Economics\TimeEntryValidation;
use App\Livewire\Portal\EmployeePortal;
use App\Models\Actividad;
use App\Models\Asignacion;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Contrato;
use App\Models\Empleado;
use App\Models\Instalacion;
use App\Models\Proyecto;
use App\Models\RegistroHora;
use App\Models\Role;
use App\Models\Turno;
use App\Models\User;
use App\Services\JornadaSemanalService;
use App\Services\MitaClockInbox;
use Illuminate\Http\Client\Request;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class MitaClockImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_fichajes_exportados_generan_un_parte_y_computan_al_validarlo(): void
    {
        $categoria = Categoria::create(['nombre' => 'Socorrista', 'codigo' => 'SOC']);
        $empleado = Empleado::create([
            'nombre' => 'Lucia',
            'apellidos' => 'Piloto',
            'categoria_id' => $categoria->id,
            'activo' => true,
            'mitaclock_ref' => 'MITA-EMP-101',
        ]);
        Contrato::create([
            'empleado_id' => $empleado->id,
            'tipo_contrato' => 'Indefinido',
            'fecha_inicio' => '2026-01-01',
            'jornada_semanal_horas' => 40,
        ]);
        $cliente = Cliente::create(['razon_social' => 'Cliente Piloto']);
        $instalacion = Instalacion::create(['cliente_id' => $cliente->id, 'nombre' => 'Piscina']);
        $actividad = Actividad::create(['nombre' => 'Socorrismo']);
        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Piloto',
            'fecha_inicio' => '2026-01-01',
        ]);
        $turno = Turno::create([
            'proyecto_id' => $proyecto->id,
            'instalacion_id' => $instalacion->id,
            'actividad_id' => $actividad->id,
            'categoria_id' => $categoria->id,
            'fecha' => '2026-06-15',
            'hora_inicio' => '2026-06-15 08:00:00',
            'hora_fin' => '2026-06-15 18:00:00',
            'plazas_necesarias' => 1,
            'estado' => Turno::ESTADO_PUBLICADO,
        ]);
        $asignacion = Asignacion::create(['turno_id' => $turno->id, 'empleado_id' => $empleado->id]);

        $this->travelTo(\Carbon\Carbon::parse('2026-06-16T12:00:00Z'));
        $rol = Role::firstOrCreate(['name' => Role::RRHH], ['display_name' => 'Recursos Humanos']);
        $rrhh = User::factory()->create();
        $rrhh->roles()->attach($rol->id);
        $this->simularMiTaClock();

        $controlHoras = Livewire::actingAs($rrhh)->test(TimeEntryValidation::class)
            ->assertSee('Importar fichajes')
            ->call('importarFichajes')
            ->assertHasNoErrors()
            ->assertSee('Sin turno asociado');

        $parte = RegistroHora::sole();
        $this->assertSame(RegistroHora::ESTADO_PENDIENTE, $parte->estado);
        $this->assertSame(90, $parte->descanso_minutos);
        $this->assertSame('8.00', $parte->horas_computables);

        $jornadas = app(JornadaSemanalService::class);
        $this->assertSame(0.0, $jornadas->calcular($empleado, '2026-06-15')['horas_validadas']);

        $rolEmpleado = Role::firstOrCreate(['name' => Role::EMPLOYEE], ['display_name' => 'Empleado']);
        $usuario = User::factory()->create(['employee_id' => $empleado->id]);
        $usuario->roles()->attach($rolEmpleado->id);
        Livewire::actingAs($usuario)->test(EmployeePortal::class)
            ->call('abrirModalImputar', $asignacion->id)
            ->assertSet('modalImputarOpen', true)
            ->assertSet('descanso_minutos', 90)
            ->set('descanso_minutos', 105)
            ->call('guardarImputacion')
            ->assertHasNoErrors();

        Livewire::actingAs($usuario)->test(TimeEntryValidation::class)
            ->assertDontSee('Importar fichajes')
            ->call('importarFichajes')
            ->assertForbidden();

        $this->actingAs($rrhh);
        $controlHoras->call('importarFichajes')->assertHasNoErrors();
        $this->assertSame('7.75', $parte->fresh()->horas_computables);
        $this->assertDatabaseCount('registros_horas', 1);
        $this->assertDatabaseCount('mitaclock_events', 8);

        $sinTurno = app(MitaClockInbox::class)->sesiones()->sole();
        $this->assertNull($sinTurno['asignacion']);
        $this->assertSame('99999999', $sinTurno['inicio']->payload['assignment_ref']);
        $turnoRecuperado = $turno->replicate();
        $turnoRecuperado->fecha = '2026-06-16';
        $turnoRecuperado->hora_inicio = '2026-06-16 08:00:00';
        $turnoRecuperado->hora_fin = '2026-06-16 09:00:00';
        $turnoRecuperado->save();
        $asignacionRecuperada = Asignacion::create(['turno_id' => $turnoRecuperado->id, 'empleado_id' => $empleado->id]);
        $controlHoras->set('asignacionesRevision.'.$sinTurno['inicio']->id, $asignacionRecuperada->id)
            ->call('vincularFichajes', $sinTurno['inicio']->id)
            ->assertHasNoErrors()
            ->assertDontSee('Sin turno asociado');
        $this->assertDatabaseHas('registros_horas', [
            'asignacion_id' => $asignacionRecuperada->id,
            'estado' => RegistroHora::ESTADO_PENDIENTE,
            'horas_computables' => 1,
        ]);

        $controlHoras->call('validar', $parte->id);

        $resumen = $jornadas->calcular($empleado, '2026-06-15');
        $this->assertSame(40.0, $resumen['jornada_contractual']);
        $this->assertSame(7.75, $resumen['horas_validadas']);
        $this->assertSame(-32.25, $resumen['diferencia_semanal']);
    }

    public function test_jornadas_olvidadas_aprobadas_concilian_partes_validados_y_generan_pendientes(): void
    {
        $fecha = '2026-12-14';
        $categoria = Categoria::create(['nombre' => 'Socorrista', 'codigo' => 'SOC']);
        $empleado = Empleado::create([
            'nombre' => 'Lucía', 'apellidos' => 'Piloto', 'categoria_id' => $categoria->id,
            'activo' => true, 'mitaclock_ref' => 'MITA-EMP-PRUEBA',
        ]);
        $cliente = Cliente::create(['razon_social' => 'Cliente Piloto']);
        $instalacion = Instalacion::create(['cliente_id' => $cliente->id, 'nombre' => 'Piscina']);
        $actividad = Actividad::create(['nombre' => 'Socorrismo']);
        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id, 'nombre' => 'Piloto', 'fecha_inicio' => $fecha,
        ]);
        $empleadoExterno = Str::uuid()->toString();
        $eventos = [];
        $parteValidado = null;

        foreach ([['08:00', '12:00', '07:00', '11:00'], ['13:00', '17:00', '12:00', '16:00']] as $i => [$inicio, $fin, $inicioUtc, $finUtc]) {
            $turno = Turno::create([
                'proyecto_id' => $proyecto->id, 'instalacion_id' => $instalacion->id,
                'actividad_id' => $actividad->id, 'categoria_id' => $categoria->id, 'plazas_necesarias' => 1,
                'fecha' => $fecha, 'hora_inicio' => "$fecha $inicio:00",
                'hora_fin' => "$fecha $fin:00", 'estado' => Turno::ESTADO_PUBLICADO,
            ]);
            $asignacion = Asignacion::create(['turno_id' => $turno->id, 'empleado_id' => $empleado->id]);
            if ($i === 0) {
                $parteValidado = RegistroHora::create([
                    'asignacion_id' => $asignacion->id, 'inicio_real' => "$fecha $inicio:00",
                    'fin_real' => "$fecha $fin:00", 'descanso_minutos' => 0,
                    'horas_computables' => 4, 'estado' => RegistroHora::ESTADO_VALIDADO,
                ]);
            }
            $solicitud = Str::uuid()->toString();
            foreach (['shift_start' => $inicioUtc, 'shift_end' => $finUtc] as $tipo => $hora) {
                $eventos[] = [
                    'event_id' => Str::uuid()->toString(), 'employee_id' => $empleadoExterno,
                    'employee_external_ref' => $empleado->mitaclock_ref, 'type' => $tipo,
                    'source' => 'admin', 'corrects_event_id' => null, 'time_source' => 'device_declared',
                    'device_declared_at_utc' => "$fecha"."T$hora:00Z",
                    'approved_shift_request_id' => $solicitud,
                ];
            }
        }

        config(['services.mitaclock' => ['url' => 'http://mitaclock.test', 'key' => 'prueba']]);
        $publicarSolicitud = false;
        Http::fake(function () use ($eventos, &$publicarSolicitud) {
            return Http::response([
                'schema_version' => 'mita-clock.v1',
                'events' => $publicarSolicitud ? $eventos : array_map(
                    fn (array $evento) => array_diff_key($evento, ['approved_shift_request_id' => true]), $eventos
                ),
            ]);
        });

        $inbox = app(MitaClockInbox::class);
        $this->assertSame(['eventos' => 4, 'partes' => 0], $inbox->traer());
        $this->assertCount(4, $inbox->sesiones());
        $publicarSolicitud = true;
        $this->assertSame(['eventos' => 0, 'partes' => 2], $inbox->traer());
        $this->assertCount(0, $inbox->sesiones());
        $this->assertDatabaseCount('registros_horas', 2);
        $this->assertSame(RegistroHora::ESTADO_VALIDADO, $parteValidado->fresh()->estado);
        $this->assertDatabaseHas('registros_horas', ['estado' => RegistroHora::ESTADO_PENDIENTE, 'horas_computables' => 4]);
        $this->assertSame(['eventos' => 0, 'partes' => 0], $inbox->traer());
    }

    private function simularMiTaClock(): void
    {
        config(['services.mitaclock' => ['url' => 'http://mitaclock.test', 'key' => 'clave-local-de-pruebas']]);
        $empleadoExterno = Str::uuid()->toString();
        $eventos = [];
        foreach ([
            ['shift_start', '2026-06-15T08:00:00Z'],
            ['break_start', '2026-06-15T12:00:00Z'],
            ['break_end', '2026-06-15T12:30:00Z'],
            ['shift_end', '2026-06-15T16:00:00Z'],
            ['shift_start', '2026-06-15T17:00:00Z'],
            ['shift_end', '2026-06-15T17:30:00Z'],
            ['shift_start', '2026-06-16T08:00:00Z'],
            ['shift_end', '2026-06-16T09:00:00Z'],
        ] as [$tipo, $fecha]) {
            $eventos[] = [
                'event_id' => Str::uuid()->toString(),
                'employee_id' => $empleadoExterno,
                'employee_external_ref' => 'MITA-EMP-101',
                'employee_name' => 'Lucia Piloto',
                'type' => $tipo,
                'source' => 'employee',
                'time_source' => 'device_declared',
                'device_declared_at_utc' => $fecha,
                'received_at_utc' => $fecha,
                'assignment_ref' => str_starts_with($fecha, '2026-06-16') ? '99999999' : null,
                'corrects_event_id' => null,
            ];
        }
        $cursor = $eventos[3]['event_id'];
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($eventos, $cursor) {
            $this->assertSame('GET', $request->method());
            $this->assertSame('http://mitaclock.test/api/mita/v1/events', explode('?', $request->url())[0]);
            $this->assertTrue($request->hasHeader('X-MiTa-Api-Key', 'clave-local-de-pruebas'));

            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $parametros);
            $siguiente = isset($parametros['after']);
            if ($siguiente) {
                $this->assertSame($cursor, $parametros['after']);
            }

            return Http::response([
                'schema_version' => 'mita-clock.v1',
                'timezone' => 'UTC',
                'events' => array_slice($eventos, $siguiente ? 4 : 0, 4),
                'next_cursor' => $siguiente ? null : $cursor,
            ]);
        });
    }
}
