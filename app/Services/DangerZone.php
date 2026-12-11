<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DangerZone
{
    public static function allows(?User $user): bool
    {
        $id = filter_var(config('danger-zone.owner_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id !== false && $user && (int) $user->getKey() === $id
            && $user->activo && $user->isSuperAdmin();
    }

    public function state(): object
    {
        return DB::table('installation_state')->where('id', 1)->first()
            ?? throw new \RuntimeException('Falta el estado de la instalación.');
    }

    public function execute(string $action, User $owner, string $sessionId): string
    {
        return DB::transaction(function () use ($action, $owner, $sessionId) {
            abort_unless(self::allows($owner->fresh()), 403);

            $query = DB::table('installation_state')->where('id', 1);
            $state = (clone $query)->lockForUpdate()->first()
                ?? throw new \RuntimeException('Falta el estado de la instalación.');

            if ($action === 'suspender') {
                $query->update(['suspended_at' => $state->suspended_at ?? now()]);

                return 'MiTa está suspendido.';
            }

            if ($action === 'reanudar') {
                $query->update(['suspended_at' => null]);

                return 'MiTa vuelve a estar disponible.';
            }

            abort_unless($action === 'vaciar', 422);

            if (! $state->suspended_at) {
                throw ValidationException::withMessages([
                    'confirmation' => 'Suspendé la instalación antes de vaciarla.',
                ]);
            }

            $this->purge($owner, $sessionId);
            $query->update(['purged_at' => now()]);

            return 'Datos de MiTa vaciados. La instalación sigue suspendida.';
        });
    }

    private function purge(User $owner, string $sessionId): void
    {
        // El cierre consolidado tiene una protección contra DELETE en la operación normal.
        switch (DB::getDriverName()) {
            case 'pgsql':
                DB::statement('TRUNCATE TABLE cierre_economicos');
                break;
            case 'sqlite':
                $trigger = DB::table('sqlite_master')
                    ->where('type', 'trigger')
                    ->where('name', 'proteger_cierre_economicos_delete')
                    ->value('sql') ?? throw new \RuntimeException('Falta la protección de cierres.');
                DB::statement('DROP TRIGGER proteger_cierre_economicos_delete');
                DB::table('cierre_economicos')->delete();
                DB::unprepared($trigger);
                break;
            default:
                throw new \RuntimeException('Este motor de base de datos no admite el vaciado.');
        }

        // Orden de dependencias. Se conservan el esquema, el propietario y los roles.
        foreach ([
            'mitaclock_events', 'sustitucion_tramos', 'sustituciones',
            'registros_horas', 'asignaciones', 'turnos', 'necesidades_servicio',
            'cierres_jornadas', 'incidencias', 'tarifas_facturacion', 'tarifas_coste',
            'movimientos_economicos', 'instalacion_proyecto', 'proyectos',
            'instalaciones', 'clientes', 'ausencias', 'contratos', 'categoria_empleado',
            'empleados', 'categorias', 'actividades',
            'password_reset_tokens', 'jobs', 'job_batches', 'failed_jobs',
        ] as $table) {
            DB::table($table)->delete();
        }

        DB::table('sessions')->where('id', '!=', $sessionId)->delete();
        DB::table('users')->where('id', '!=', $owner->getKey())->delete();
    }
}
