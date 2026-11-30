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
}
