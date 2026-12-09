<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Comunicados deja de colgar de finance.view: ver el historial pasa a communications.view.
 * Quien tenía finance.view (vía ver la sección) o finance.announcements (vía crear/enviar) recibe el permiso nuevo,
 * tanto a nivel rol como directo, así nadie pierde acceso. Crear y enviar siguen con finance.announcements.
 * En una base vacía no hace nada: los roles y sus permisos los crea el seeder.
 */
return new class extends Migration
{
    private const SOURCES = ['finance.view', 'finance.announcements'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate('communications.view', 'web');

        $sources = Permission::whereIn('name', self::SOURCES)->where('guard_name', 'web')->pluck('id');

        if ($sources->isNotEmpty()) {
            Role::whereHas('permissions', fn ($q) => $q->whereIn('permissions.id', $sources))->get()
                ->each(fn (Role $role) => $role->givePermissionTo('communications.view'));
            User::whereHas('permissions', fn ($q) => $q->whereIn('permissions.id', $sources))->get()
                ->each(fn (User $user) => $user->givePermissionTo('communications.view'));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'communications.view')->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
