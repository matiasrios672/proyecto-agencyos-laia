<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** El CEO ve la presencia del equipo (nunca la del Desarrollador: eso lo resuelve PresenceController). */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('employees.presence', 'web');
        Role::where('name', 'dueno')->where('guard_name', 'web')->first()?->givePermissionTo('employees.presence');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', 'dueno')->where('guard_name', 'web')->first()?->revokePermissionTo('employees.presence');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
