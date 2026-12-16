<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\TarifaFacturacion;
use App\Models\User;

class TarifaFacturacionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin()
            || $user->hasRole([
                Role::ACCOUNTANT,
                Role::RRHH,
            ]);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin()
            || $user->hasRole([Role::ACCOUNTANT]);
    }

    public function update(
        User $user,
        TarifaFacturacion $tarifa
    ): bool {
        return $this->create($user);
    }

    public function delete(User $user, TarifaFacturacion $tarifa): bool
    {
        return $this->update($user, $tarifa);
    }

    public function view(
        User $user,
        TarifaFacturacion $tarifa
    ): bool {
        return $this->viewAny($user);
    }
}
