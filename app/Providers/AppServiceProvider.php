<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Administrador tiene acceso total por defecto
        Gate::before(function (User $user) {
            return $user->isAdmin() ? true : null;
        });

        // El Superadministrador puede acceder a todos los módulos.
        Blade::if('role', function (string $role) {
            $user = auth()->user();

            return $user && (
                $user->isSuperAdmin() ||
                $user->hasRole($role)
            );
        });

        Blade::if('hasanyrole', function (array|string $roles) {
            $user = auth()->user();

            return $user && (
                $user->isSuperAdmin() ||
                $user->hasRole((array) $roles)
            );
        });

        Gate::define('consultarJornadas', function (User $user): bool {
            return $user->isSuperAdmin()
                || $user->hasRole([
                    \App\Models\Role::ADMIN,
                    \App\Models\Role::RRHH,
                ]);
        });
        
        Gate::define('consultarSustituciones', function (User $user): bool {
            return $user->isSuperAdmin()
                || $user->hasRole([
                    \App\Models\Role::ADMIN,
                    \App\Models\Role::RRHH,
                    \App\Models\Role::COORDINATOR,
                    \App\Models\Role::PLANNER,
                ]);
        });

        Gate::define('registrarSustituciones', function (User $user): bool {
            return $user->isSuperAdmin()
                || $user->hasRole([
                    'admin',
                    'rrhh',
                    'coordinator',
                ]);
        });
    }
}
