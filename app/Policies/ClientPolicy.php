<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;

class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('clients.view') || $user->can('clients.view_all');
    }

    public function view(User $user, Client $client): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $user->can('clients.view_all') || $client->users()->whereKey($user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('clients.create');
    }

    public function update(User $user, Client $client): bool
    {
        return $user->can('clients.edit') && $this->view($user, $client);
    }

    public function delete(User $user, Client $client): bool
    {
        return $user->can('clients.delete') && $this->view($user, $client);
    }

    /** Ver la papelera de clientes eliminados. */
    public function viewTrashed(User $user): bool
    {
        return $user->can('clients.restore');
    }

    /** Restaurar un cliente eliminado (no pasa por `view`: un eliminado no tiene equipo visible). */
    public function restore(User $user, Client $client): bool
    {
        return $user->can('clients.restore');
    }

    /** Asignar empleados al cliente. */
    public function assign(User $user, Client $client): bool
    {
        return $user->can('clients.assign') && $this->view($user, $client);
    }

    /** Ver montos y reparto de los servicios contratados (el empleado solo ve nombre y estado). */
    public function viewFinance(User $user, Client $client): bool
    {
        return $user->can('finance.view') && $this->view($user, $client);
    }

    /** Alta, edición y baja de servicios contratados (monto, vencimiento, empleado, reparto). */
    public function manageServices(User $user, Client $client): bool
    {
        return $user->can('finance.services') && $this->view($user, $client);
    }

    /** Leer / copiar credenciales de la bóveda. */
    public function revealVault(User $user, Client $client): bool
    {
        return $user->can('vault.view') && $this->view($user, $client);
    }

    /** Agregar credenciales. */
    public function createVault(User $user, Client $client): bool
    {
        return $user->can('vault.create') && $this->view($user, $client);
    }

    public function editVault(User $user, Client $client): bool
    {
        return $user->can('vault.edit') && $this->view($user, $client);
    }

    public function deleteVault(User $user, Client $client): bool
    {
        return $user->can('vault.delete') && $this->view($user, $client);
    }

    /** Alguna acción de escritura sobre la bóveda (para mostrar u ocultar la sección en la pantalla). */
    public function manageVault(User $user, Client $client): bool
    {
        return $this->createVault($user, $client) || $this->editVault($user, $client) || $this->deleteVault($user, $client);
    }
}
