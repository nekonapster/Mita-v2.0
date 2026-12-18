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
        Gate::before(function (
            User $user,
            string $ability,
            array $arguments
        ) {
            if (
                in_array($ability, ['deleteAny', 'forceDelete', 'forceDeleteAny'], true)
                && (
                    ($arguments[0] ?? null) instanceof \App\Models\TarifaFacturacion
                    || ($arguments[0] ?? null) === \App\Models\TarifaFacturacion::class
                )
            ) {
                return false;
            }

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

        Gate::define('consultarInformesSVC', function (User $user): bool {
            return $user->isAdmin() || $user->hasRole([
                \App\Models\Role::ACCOUNTANT,
                \App\Models\Role::RRHH,
            ]);
        });

        Gate::define('exportarInformesSVC', function (User $user): bool {
            return $user->isAdmin() || $user->hasRole([
                \App\Models\Role::ACCOUNTANT,
            ]);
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

        Gate::define('resolverAusencias', function (User $user): bool {
            return $user->isRrhh()
                || (config('ausencias.coordinador_puede_resolver')
                    && $user->hasRole(\App\Models\Role::COORDINATOR));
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
