<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class InitializeMita extends Command
{
    protected $signature = 'mita:initialize';

    protected $description = 'Inicializa MiTa sin generar datos de demostración';

    public function handle(): int
    {
        $password = null;

        $superadminExiste = User::whereHas(
            'roles',
            fn($query) => $query->where('name', Role::SUPERADMIN)
        )->exists();

        if (!$superadminExiste) {
            $emailOcupado = User::whereRaw(
                'LOWER(email) = ?',
                ['neko@mita.com']
            )->exists();

            if ($emailOcupado) {
                $this->error(
                    'El email del Superadministrador ya pertenece a otro usuario.'
                );

                return self::FAILURE;
            }

            $password = $this->secret(
                'Nueva contraseña del Superadministrador'
            );

            if (!$password || mb_strlen($password) < 12) {
                $this->error(
                    'La contraseña debe tener al menos 12 caracteres.'
                );

                return self::FAILURE;
            }

            $confirmation = $this->secret('Repetí la contraseña');

            if ($password !== $confirmation) {
                $this->error('Las contraseñas no coinciden.');

                return self::FAILURE;
            }
        }

        DB::transaction(function () use ($password) {
            $roles = [
                Role::SUPERADMIN => [
                    'display_name' => 'Superadministrador',
                    'description' => 'Acceso total y protegido al sistema',
                ],
                Role::ADMIN => [
                    'display_name' => 'Administrador',
                    'description' => 'Administración general del sistema',
                ],
                Role::RRHH => [
                    'display_name' => 'Recursos Humanos',
                    'description' => 'Gestión laboral y de personal',
                ],
                Role::PLANNER => [
                    'display_name' => 'Planificador',
                    'description' => 'Gestión de proyectos y planificación',
                ],
                Role::COORDINATOR => [
                    'display_name' => 'Coordinador',
                    'description' => 'Coordinación operativa',
                ],
                Role::ACCOUNTANT => [
                    'display_name' => 'Contable',
                    'description' => 'Gestión económica y financiera',
                ],
                Role::EMPLOYEE => [
                    'display_name' => 'Empleado',
                    'description' => 'Acceso al portal del empleado',
                ],
            ];

            foreach ($roles as $name => $attributes) {
                Role::firstOrCreate(
                    ['name' => $name],
                    $attributes
                );
            }

            $superadminRole = Role::where(
                'name',
                Role::SUPERADMIN
            )->lockForUpdate()->firstOrFail();

            if (!$superadminRole->users()->exists()) {
                $user = User::create([
                    'name' => 'Nekonapster',
                    'email' => 'neko@mita.com',
                    'password' => Hash::make($password),
                    'employee_id' => null,
                    'activo' => true,
                ]);

                $user->roles()->attach($superadminRole->id);
            }
        });

        $this->info('MiTa inicializado correctamente.');

        return self::SUCCESS;
    }
}
