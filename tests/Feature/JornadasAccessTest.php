<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JornadasAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrador_puede_acceder_a_computo_de_jornadas(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $this->actingAs($admin)
            ->get('/rrhh/jornadas')
            ->assertOk();
    }
    public function test_empleado_no_puede_acceder_a_computo_de_jornadas(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::EMPLOYEE],
            ['display_name' => 'Empleado']
        );

        $empleado = User::factory()->create();
        $empleado->roles()->attach($rol->id);

        $this->actingAs($empleado)
            ->get('/rrhh/jornadas')
            ->assertForbidden();
    }
    public function test_administrador_ve_empleados_en_computo_de_jornadas(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Martin',
            'apellidos' => 'Prueba',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        \App\Models\Contrato::create([
            'empleado_id' => $empleado->id,
            'tipo_contrato' => 'Indefinido',
            'fecha_inicio' => '2026-01-01',
            'jornada_semanal_horas' => 37,
        ]);

        $this->actingAs($admin)
            ->get('/rrhh/jornadas')
            ->assertOk()
            ->assertSee('Martin Prueba')
            ->assertSee('37');
    }

    public function test_pantalla_jornadas_muestra_calculo_semanal_del_empleado(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Martin',
            'apellidos' => 'Prueba',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        \App\Models\Contrato::create([
            'empleado_id' => $empleado->id,
            'tipo_contrato' => 'Indefinido',
            'fecha_inicio' => '2026-01-01',
            'jornada_semanal_horas' => 37,
        ]);

        $this->actingAs($admin)
            ->get('/rrhh/jornadas?semana=2026-06-08')
            ->assertOk()
            ->assertSee('Martin Prueba')
            ->assertSee('Horas validadas')
            ->assertSee('Diferencia semanal')
            ->assertSee('-37');
    }
    public function test_pantalla_jornadas_permite_consultar_una_semana_concreta(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $this->actingAs($admin)
            ->get('/rrhh/jornadas?semana=2026-06-08')
            ->assertOk()
            ->assertSee('Semana del 2026-06-08');
    }
    public function test_pantalla_jornadas_muestra_columnas_de_planificacion_y_pendientes(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $this->actingAs($admin)
            ->get('/rrhh/jornadas?semana=2026-06-08')
            ->assertOk()
            ->assertSee('Horas planificadas')
            ->assertSee('Horas pendientes');
    }

    public function test_pantalla_jornadas_muestra_columna_bolsa_acumulada(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $this->actingAs($admin)
            ->get('/rrhh/jornadas?semana=2026-06-08')
            ->assertOk()
            ->assertSee('Bolsa acumulada');
    }

    public function test_administrador_puede_exportar_jornadas_a_csv(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Livewire\Rrhh\JornadasIndex::class)
            ->call('exportarCsv', '2026-06-08')
            ->assertFileDownloaded('jornadas-2026-06-08.csv');
    }

    public function test_exportacion_csv_incluye_encabezados_compatibles_con_excel(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $encabezados = implode(';', [
            'Empleado',
            'Semana',
            'Jornada contractual',
            'Horas planificadas',
            'Horas pendientes',
            'Horas validadas',
            'Diferencia semanal',
            'Bolsa acumulada',
            'Estado',
        ]);

        $contenidoEsperado = "\xEF\xBB\xBF" . implode(';', [
            'Empleado',
            'Semana',
            '"Jornada contractual"',
            '"Horas planificadas"',
            '"Horas pendientes"',
            '"Horas validadas"',
            '"Diferencia semanal"',
            '"Bolsa acumulada"',
            'Estado',
        ]) . "\n";

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Livewire\Rrhh\JornadasIndex::class)
            ->call('exportarCsv', '2026-06-08')
            ->assertFileDownloaded(
                'jornadas-2026-06-08.csv',
                $this->csvJornadasConDetalle($contenidoEsperado)
            );
    }

    public function test_exportacion_csv_incluye_empleado_sin_horas_con_valores_numericos(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        \App\Models\Empleado::create([
            'nombre' => 'Ana',
            'apellidos' => 'García',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        $cabeceras = [
            'Empleado',
            'Semana',
            'Jornada contractual',
            'Horas planificadas',
            'Horas pendientes',
            'Horas validadas',
            'Diferencia semanal',
            'Bolsa acumulada',
            'Estado',
        ];

        $fila = [
            'Ana García',
            '2026-06-08',
            '0,00',
            '0,00',
            '0,00',
            '0,00',
            '0,00',
            'Pendiente de apertura',
            'Provisional',
        ];

        $salida = fopen('php://temp', 'w+');

        fwrite($salida, "\xEF\xBB\xBF");
        fputcsv($salida, $cabeceras, ';');
        fputcsv($salida, $fila, ';');

        rewind($salida);
        $contenidoEsperado = stream_get_contents($salida);
        fclose($salida);

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Livewire\Rrhh\JornadasIndex::class)
            ->call('exportarCsv', '2026-06-08')
            ->assertFileDownloaded(
                'jornadas-2026-06-08.csv',
                $this->csvJornadasConDetalle($contenidoEsperado)
            );
    }

    public function test_pantalla_jornadas_muestra_bolsa_y_estado_en_orden_correcto(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        \App\Models\Empleado::create([
            'nombre' => 'Ana',
            'apellidos' => 'García',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        $this->actingAs($admin)
            ->get('/rrhh/jornadas?semana=2026-06-08')
            ->assertOk()
            ->assertSeeInOrder([
                'Pendiente de apertura',
                'Provisional',
            ]);
    }

    public function test_menu_rrhh_incluye_acceso_a_jornadas(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee(route('rrhh.jornadas'), false)
            ->assertSee('Cómputo de Jornadas');
    }

    public function test_rrhh_puede_cerrar_semana_desde_jornadas(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::RRHH],
            ['display_name' => 'Recursos Humanos']
        );


        $rrhh = User::factory()->create();
        $rrhh->roles()->attach($rol->id);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Ana',
            'apellidos' => 'García',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        // La semana actual todavía no ha terminado.
        // No debe ofrecerse la opción de consolidarla.
        \Illuminate\Support\Carbon::setTestNow('2026-12-01 12:00:00');

        $this->actingAs($rrhh)
            ->get('/rrhh/jornadas?semana=2026-11-30')
            ->assertOk()
            ->assertDontSee('Cerrar semana')
            ->assertSee('Provisional')
            ->assertDontSee('Consolidada');

        \Illuminate\Support\Carbon::setTestNow();

        \App\Models\Contrato::create([
            'empleado_id' => $empleado->id,
            'tipo_contrato' => 'Indefinido',
            'fecha_inicio' => '2026-01-01',
            'jornada_semanal_horas' => 25,
        ]);

        // En una semana histórica abierta debe aparecer el botón.
        $this->actingAs($rrhh)
            ->get('/rrhh/jornadas?semana=2026-06-08')
            ->assertOk()
            ->assertSee('Cerrar semana')
            ->assertSee('wire:confirm=', false);

        // Comprobar que RRHH puede ejecutar el cierre.
        \Livewire\Livewire::withQueryParams([
            'semana' => '2026-06-08',
        ])
            ->actingAs($rrhh)
            ->test(\App\Livewire\Rrhh\JornadasIndex::class)
            ->assertSee('Semana del 2026-06-08')
            ->call('cerrarSemana', $empleado->id, '2026-06-08')
            ->assertHasNoErrors()
            ->assertSee('Semana del 2026-06-08')
            ->assertSee('Cerrada');

        $this->assertDatabaseHas('cierres_jornadas', [
            'empleado_id' => $empleado->id,
            'semana_inicio' => '2026-06-08',
            'cerrado_por' => $rrhh->id,
        ]);
    }

    public function test_jornadas_muestra_estado_cerrado_tras_consolidar_semana(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::RRHH],
            ['display_name' => 'Recursos Humanos']
        );

        $rrhh = User::factory()->create();
        $rrhh->roles()->attach($rol->id);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Ana',
            'apellidos' => 'García',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        \App\Models\Contrato::create([
            'empleado_id' => $empleado->id,
            'tipo_contrato' => 'Indefinido',
            'fecha_inicio' => '2026-01-01',
            'jornada_semanal_horas' => 25,
        ]);

        \Livewire\Livewire::actingAs($rrhh)
            ->test(\App\Livewire\Rrhh\JornadasIndex::class)
            ->call('cerrarSemana', $empleado->id, '2026-06-08')
            ->assertHasNoErrors();

        $this->actingAs($rrhh)
            ->get('/rrhh/jornadas?semana=2026-06-08')
            ->assertOk()
            ->assertSee('Cerrada');
    }


    public function test_jornada_cerrada_conserva_horas_aunque_cambie_el_contrato(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::RRHH],
            ['display_name' => 'Recursos Humanos']
        );

        $rrhh = User::factory()->create();
        $rrhh->roles()->attach($rol->id);

        $categoria = \App\Models\Categoria::create([
            'nombre' => 'Socorrista',
            'codigo' => 'SOC',
        ]);

        $empleado = \App\Models\Empleado::create([
            'nombre' => 'Ana',
            'apellidos' => 'García',
            'categoria_id' => $categoria->id,
            'activo' => true,
        ]);

        $contrato = \App\Models\Contrato::create([
            'empleado_id' => $empleado->id,
            'tipo_contrato' => 'Indefinido',
            'fecha_inicio' => '2026-01-01',
            'jornada_semanal_horas' => 25,
        ]);

        \Livewire\Livewire::actingAs($rrhh)
            ->test(\App\Livewire\Rrhh\JornadasIndex::class)
            ->call('cerrarSemana', $empleado->id, '2026-06-08')
            ->assertHasNoErrors();

        // Modificamos el contrato después de cerrar la semana.
        $contrato->update([
            'jornada_semanal_horas' => 40,
        ]);

        // Consultamos nuevamente la semana cerrada.
        $respuesta = $this->actingAs($rrhh)
            ->get('/rrhh/jornadas?semana=2026-06-08');

        $respuesta->assertOk()
            ->assertSee('Cerrada')
            ->assertSee('-25 h');

        // La columna contractual debe conservar las 25 horas
        // consolidadas, aunque el contrato ahora indique 40.
        $this->assertMatchesRegularExpression(
            '/<td class="p-3">(?:(?!<\/td>).)*\b25,00\b/s',
            $respuesta->getContent()
        );


        // El CSV también debe conservar los valores del cierre.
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
            'Ana García',
            '2026-06-08',
            '25,00',
            '0,00',
            '0,00',
            '0,00',
            '-25,00',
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
                $this->csvJornadasConDetalle($contenidoEsperado, [], '-25,00')
            );
    }
}
