<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos nuevos:
 *  - employees.presence: ver estado (activo / ausente / desconectado), última vez y ubicación del equipo.
 *    Nadie lo recibe automáticamente: lo reparte el Desarrollador desde la matriz.
 *  - admin.permissions y admin.settings: el CEO gestiona roles/permisos y la configuración no técnica.
 * Al rol CEO (dueno) se le suman los permisos de administración no técnicos. En una base vacía no hace nada
 * con los roles: los crea el seeder.
 */
return new class extends Migration
{
    private const NEW = ['employees.presence', 'admin.permissions', 'admin.settings'];

    private const CEO = ['admin.mail_templates', 'admin.audit', 'admin.permissions', 'admin.settings'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([...self::NEW, ...self::CEO] as $name) {
            Permission::findOrCreate($name, 'web');
        }

        Role::where('name', 'dueno')->where('guard_name', 'web')->first()?->givePermissionTo(self::CEO);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::NEW)->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
