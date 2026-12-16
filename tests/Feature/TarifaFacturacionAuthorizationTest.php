<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TarifaFacturacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class TarifaFacturacionAuthorizationTest extends TestCase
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

    public function test_contabilidad_puede_consultar_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $this->assertTrue(
            Gate::forUser($usuario)->allows(
                'viewAny',
                TarifaFacturacion::class
            )
        );
    }

    public function test_rrhh_puede_consultar_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::RRHH);

        $this->assertTrue(
            Gate::forUser($usuario)->allows(
                'viewAny',
                TarifaFacturacion::class
            )
        );
    }

    public function test_empleado_no_puede_consultar_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::EMPLOYEE);

        $this->assertFalse(
            Gate::forUser($usuario)->allows(
                'viewAny',
                TarifaFacturacion::class
            )
        );
    }
    public function test_contabilidad_puede_crear_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $this->assertTrue(
            Gate::forUser($usuario)->allows(
                'create',
                TarifaFacturacion::class
            )
        );
    }

    public function test_rrhh_no_puede_crear_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::RRHH);

        $this->assertFalse(
            Gate::forUser($usuario)->allows(
                'create',
                TarifaFacturacion::class
            )
        );
    }

    public function test_empleado_no_puede_crear_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::EMPLOYEE);

        $this->assertFalse(
            Gate::forUser($usuario)->allows(
                'create',
                TarifaFacturacion::class
            )
        );
    }
    public function test_contabilidad_puede_modificar_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $tarifa = new TarifaFacturacion();

        $this->assertTrue(
            Gate::forUser($usuario)->allows('update', $tarifa)
        );
    }

    public function test_rrhh_no_puede_modificar_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::RRHH);

        $tarifa = new TarifaFacturacion();

        $this->assertFalse(
            Gate::forUser($usuario)->allows('update', $tarifa)
        );
    }

    public function test_empleado_no_puede_modificar_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::EMPLOYEE);

        $tarifa = new TarifaFacturacion();

        $this->assertFalse(
            Gate::forUser($usuario)->allows('update', $tarifa)
        );
    }
    public function test_administrador_puede_eliminar_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ADMIN);

        $tarifa = new TarifaFacturacion();

        $this->assertTrue(
            Gate::forUser($usuario)->allows('delete', $tarifa)
        );
    }

    public function test_contabilidad_puede_eliminar_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ACCOUNTANT);

        $tarifa = new TarifaFacturacion();

        $this->assertTrue(
            Gate::forUser($usuario)->allows('delete', $tarifa)
        );
    }

    public function test_rrhh_no_puede_eliminar_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::RRHH);

        $tarifa = new TarifaFacturacion();

        $this->assertFalse(
            Gate::forUser($usuario)->allows('delete', $tarifa)
        );
    }

    public function test_empleado_no_puede_eliminar_tarifas_de_facturacion(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::EMPLOYEE);

        $tarifa = new TarifaFacturacion();

        $this->assertFalse(
            Gate::forUser($usuario)->allows('delete', $tarifa)
        );
    }
    public function test_administrador_puede_eliminar_tarifas_solo_individualmente(): void
    {
        $usuario = $this->crearUsuarioConRol(Role::ADMIN);

        $tarifa = new TarifaFacturacion();

        $gate = Gate::forUser($usuario);

        $this->assertTrue(
            $gate->allows('viewAny', TarifaFacturacion::class)
        );

        $this->assertTrue(
            $gate->allows('view', $tarifa)
        );

        $this->assertTrue(
            $gate->allows('create', TarifaFacturacion::class)
        );

        $this->assertTrue(
            $gate->allows('update', $tarifa)
        );

        $this->assertTrue(
            $gate->allows('delete', $tarifa)
        );

        $this->assertFalse(
            $gate->allows('deleteAny', TarifaFacturacion::class)
        );

        $this->assertFalse(
            $gate->allows('forceDelete', $tarifa)
        );

        $this->assertFalse(
            $gate->allows('forceDeleteAny', TarifaFacturacion::class)
        );
    }
    
    public function test_verifica_la_matriz_de_permisos_de_tarifas(): void
    {
        $matriz = [
            Role::SUPERADMIN  => [true, true, true, true],
            Role::ADMIN       => [true, true, true, true],
            Role::ACCOUNTANT  => [true, true, true, true],
            Role::RRHH        => [true, true, false, false],
            Role::PLANNER     => [false, false, false, false],
            Role::COORDINATOR => [false, false, false, false],
            Role::EMPLOYEE    => [false, false, false, false],
        ];

        $tarifa = new TarifaFacturacion();

        foreach ($matriz as $rol => $permisos) {
            $usuario = $this->crearUsuarioConRol($rol);

            $gate = Gate::forUser($usuario);

            $this->assertSame(
                $permisos[0],
                $gate->allows('viewAny', TarifaFacturacion::class),
                "Error en viewAny para el rol {$rol}"
            );

            $this->assertSame(
                $permisos[1],
                $gate->allows('view', $tarifa),
                "Error en view para el rol {$rol}"
            );

            $this->assertSame(
                $permisos[2],
                $gate->allows('create', TarifaFacturacion::class),
                "Error en create para el rol {$rol}"
            );

            $this->assertSame(
                $permisos[3],
                $gate->allows('update', $tarifa),
                "Error en update para el rol {$rol}"
            );

            $this->assertSame($permisos[3],
                $gate->allows('delete', $tarifa),
                "Error en delete para el rol {$rol}"
            );
        }
    }
}
