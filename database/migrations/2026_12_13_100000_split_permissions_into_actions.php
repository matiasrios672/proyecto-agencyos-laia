<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Divide los permisos "manage" en acciones puntuales. A cada rol y a cada persona que tenía el permiso viejo se le
 * dan todos los nuevos equivalentes, así nadie pierde (ni gana) accesos; después el permiso viejo se elimina.
 * En una base vacía no hace nada: los roles y sus permisos los crea el seeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Los permisos nuevos tienen que existir antes de asignarlos.
        foreach (config('laia.permissions') as $group) {
            foreach (array_keys($group) as $name) {
                Permission::findOrCreate($name, 'web');
            }
        }

        $map = config('laia.legacy_permissions') + config('laia.legacy_extra');

        foreach ($map as $old => $new) {
            $legacy = Permission::where('name', $old)->where('guard_name', 'web')->first();
            if (! $legacy) {
                continue;
            }

            // En quienes tienen el permiso viejo se conserva: quotes.view sigue existiendo (solo suma catalog.view).
            Role::whereHas('permissions', fn ($q) => $q->whereKey($legacy->id))->get()
                ->each(fn (Role $role) => $role->givePermissionTo($new));
            User::whereHas('permissions', fn ($q) => $q->whereKey($legacy->id))->get()
                ->each(fn ($user) => $user->givePermissionTo($new));

            if (array_key_exists($old, config('laia.legacy_permissions'))) {
                $legacy->delete(); // quita también sus asignaciones
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Irreversible a propósito: volver a juntar acciones daría permisos distintos a los que cada persona tenía.
    }
};
