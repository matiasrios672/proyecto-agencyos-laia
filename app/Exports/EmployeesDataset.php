<?php

namespace App\Exports;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Builder;

/**
 * Equipo. Sin datos bancarios, sin presencia ni ubicación y sin nada de seguridad (2FA, contraseñas):
 * esos datos tienen su propio permiso y no se exportan.
 */
class EmployeesDataset extends Dataset
{
    public function key(): string
    {
        return 'equipo';
    }

    public function label(): string
    {
        return 'Equipo';
    }

    public function permission(): string
    {
        return 'employees.export';
    }

    public function allows(User $user): bool
    {
        return $user->can('employees.export') && $user->can('employees.view');
    }

    public function with(): array
    {
        return ['roles'];
    }

    public function query(User $user, array $filters): Builder
    {
        // Las mismas personas que ve la pantalla «Equipo».
        return User::query()->withCount('clients')
            ->role($user->isSysadmin() ? ['sysadmin', ...Roles::staff()] : Roles::staff())
            ->orderByDesc('is_active')->orderBy('name');
    }

    protected function definitions(): array
    {
        return [
            'name' => ['label' => 'Nombre', 'group' => 'Datos', 'default' => true, 'value' => fn (User $u) => $u->name],
            'email' => ['label' => 'Email', 'group' => 'Datos', 'default' => true, 'value' => fn (User $u) => $u->email],
            'job_title' => ['label' => 'Puesto', 'group' => 'Datos', 'default' => true, 'value' => fn (User $u) => $u->job_title],
            'role' => ['label' => 'Rol', 'group' => 'Datos', 'default' => true, 'value' => fn (User $u) => Roles::label($u->roleName())],
            'state' => ['label' => 'Estado de la cuenta', 'group' => 'Cuenta', 'default' => true, 'value' => fn (User $u) => match ($u->accountState()) {
                'inactive' => 'De baja', 'pending' => 'Invitación pendiente', default => 'Activa',
            }],
            'clients_count' => ['label' => 'Clientes asignados', 'group' => 'Cuenta', 'value' => fn (User $u) => (int) $u->clients_count],
            'created_at' => ['label' => 'Alta', 'group' => 'Cuenta', 'value' => fn (User $u) => $u->created_at],
        ];
    }
}
