<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class InitializeMitaCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_inicializador_crea_los_siete_roles_del_sistema(): void
    {
        $this->artisan('mita:initialize')
            ->expectsQuestion('Nueva contraseña del Superadministrador', 'TestMita2026!Seguro')
            ->expectsQuestion('Repetí la contraseña', 'TestMita2026!Seguro')
            ->assertExitCode(0);

        $roles = [
            Role::SUPERADMIN,
            Role::ADMIN,
            Role::RRHH,
            Role::PLANNER,
            Role::COORDINATOR,
            Role::ACCOUNTANT,
            Role::EMPLOYEE,
        ];

        foreach ($roles as $role) {
            $this->assertDatabaseHas('roles', [
                'name' => $role,
            ]);
        }

        $this->assertDatabaseCount('roles', 7);
    }

    public function test_inicializador_crea_superadmin_activo_con_password_seguro(): void
    {
        $password = 'TestMita2026!Seguro';

        $this->artisan('mita:initialize')
            ->expectsQuestion(
                'Nueva contraseña del Superadministrador',
                $password
            )
            ->expectsQuestion('Repetí la contraseña', $password)
            ->assertExitCode(0);

        $user = User::where('email', 'neko@mita.com')->firstOrFail();

        $this->assertSame('Nekonapster', $user->name);
        $this->assertTrue($user->activo);
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->isAdmin());
        $this->assertNull($user->employee_id);

        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('role_user', 1);
    }

    public function test_inicializador_rechaza_password_demasiado_corto(): void
    {
        $rolesIniciales = Role::count();

        $this->artisan('mita:initialize')
            ->expectsQuestion(
                'Nueva contraseña del Superadministrador',
                '123456'
            )
            ->expectsOutput(
                'La contraseña debe tener al menos 12 caracteres.'
            )
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('role_user', 0);
        $this->assertDatabaseCount('roles', $rolesIniciales);
    }

    public function test_inicializador_rechaza_passwords_distintos(): void
    {
        $rolesIniciales = Role::count();

        $this->artisan('mita:initialize')
            ->expectsQuestion(
                'Nueva contraseña del Superadministrador',
                'TestMita2026!Seguro'
            )
            ->expectsQuestion(
                'Repetí la contraseña',
                'OtraPassword2026!'
            )
            ->expectsOutput('Las contraseñas no coinciden.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('role_user', 0);
        $this->assertDatabaseCount('roles', $rolesIniciales);
    }

    public function test_inicializador_puede_ejecutarse_dos_veces_sin_modificar_superadmin(): void
    {
        $password = 'TestMita2026!Seguro';

        $this->artisan('mita:initialize')
            ->expectsQuestion(
                'Nueva contraseña del Superadministrador',
                $password
            )
            ->expectsQuestion('Repetí la contraseña', $password)
            ->assertExitCode(0);

        $user = User::where('email', 'neko@mita.com')->firstOrFail();

        $idOriginal = $user->id;
        $hashOriginal = $user->password;

        // Segunda ejecución: no debe solicitar contraseña.
        $this->artisan('mita:initialize')
            ->assertExitCode(0);

        $user = User::where('email', 'neko@mita.com')->firstOrFail();

        $this->assertSame($idOriginal, $user->id);
        $this->assertSame($hashOriginal, $user->password);
        $this->assertTrue($user->activo);
        $this->assertTrue($user->isSuperAdmin());

        $this->assertDatabaseCount('roles', 7);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('role_user', 1);
    }

    public function test_inicializador_rechaza_email_ocupado_por_otro_usuario(): void
    {
        $user = User::factory()->create([
            'email' => 'neko@mita.com',
            'activo' => true,
        ]);

        $hashOriginal = $user->password;
        $rolesIniciales = Role::count();

        $this->artisan('mita:initialize')
            ->expectsOutput(
                'El email del Superadministrador ya pertenece a otro usuario.'
            )
            ->assertExitCode(1);

        $user->refresh();

        $this->assertSame($hashOriginal, $user->password);
        $this->assertFalse($user->isSuperAdmin());
        $this->assertTrue($user->activo);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('roles', $rolesIniciales);
        $this->assertDatabaseCount('role_user', 0);
    }

    public function test_inicializador_detecta_email_ocupado_en_mayusculas(): void
    {
        $user = User::factory()->create([
            'email' => 'NEKO@MITA.COM',
            'activo' => true,
        ]);

        $this->artisan('mita:initialize')
            ->expectsOutput(
                'El email del Superadministrador ya pertenece a otro usuario.'
            )
            ->assertExitCode(1);

        $this->assertFalse($user->fresh()->isSuperAdmin());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('role_user', 0);
    }

    public function test_inicializador_conserva_usuarios_y_roles_existentes(): void
    {
        $role = Role::create([
            'name' => Role::RRHH,
            'display_name' => 'Recursos Humanos',
        ]);

        $user = User::factory()->create([
            'activo' => true,
        ]);

        $user->roles()->attach($role->id);

        $datosOriginales = $user->fresh()->getRawOriginal();

        $this->artisan('mita:initialize')
            ->expectsQuestion(
                'Nueva contraseña del Superadministrador',
                'TestMita2026!Seguro'
            )
            ->expectsQuestion(
                'Repetí la contraseña',
                'TestMita2026!Seguro'
            )
            ->assertExitCode(0);

        $this->assertSame(
            $datosOriginales,
            $user->fresh()->getRawOriginal()
        );

        $this->assertTrue($user->fresh()->hasRole(Role::RRHH));
        $this->assertFalse($user->fresh()->isSuperAdmin());

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('roles', 7);
        $this->assertDatabaseCount('role_user', 2);
    }

    public function test_inicializador_no_genera_datos_de_demostracion(): void
    {
        $this->artisan('mita:initialize')
            ->expectsQuestion(
                'Nueva contraseña del Superadministrador',
                'TestMita2026!Seguro'
            )
            ->expectsQuestion(
                'Repetí la contraseña',
                'TestMita2026!Seguro'
            )
            ->assertExitCode(0);

        $modelos = [
            \App\Models\Categoria::class,
            \App\Models\Actividad::class,
            \App\Models\Empleado::class,
            \App\Models\Contrato::class,
            \App\Models\Cliente::class,
            \App\Models\Instalacion::class,
            \App\Models\Proyecto::class,
            \App\Models\NecesidadServicio::class,
            \App\Models\Turno::class,
            \App\Models\Asignacion::class,
            \App\Models\RegistroHora::class,
            \App\Models\Ausencia::class,
            \App\Models\Incidencia::class,
            \App\Models\TarifaCoste::class,
            \App\Models\TarifaFacturacion::class,
            \App\Models\MovimientoEconomico::class,
        ];

        foreach ($modelos as $modelo) {
            $this->assertDatabaseCount(
                (new $modelo())->getTable(),
                0
            );
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('roles', 7);
        $this->assertDatabaseCount('role_user', 1);
    }

    public function test_inicializador_revierte_cambios_si_falla_creacion_superadmin(): void
    {
        $rolesIniciales = Role::count();

        User::creating(function (User $user) {
            if ($user->email === 'neko@mita.com') {
                throw new \RuntimeException(
                    'Fallo simulado durante la inicialización'
                );
            }
        });

        try {
            $this->artisan('mita:initialize')
                ->expectsQuestion(
                    'Nueva contraseña del Superadministrador',
                    'TestMita2026!Seguro'
                )
                ->expectsQuestion(
                    'Repetí la contraseña',
                    'TestMita2026!Seguro'
                )
                ->run();

            $this->fail('Se esperaba una excepción.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Fallo simulado durante la inicialización',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('roles', $rolesIniciales);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('role_user', 0);
    }
}
