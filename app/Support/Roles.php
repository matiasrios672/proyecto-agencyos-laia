<?php

namespace App\Support;

use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Roles del equipo. Hay tres de base (config/laia.php) y los que se creen desde «Roles y permisos».
 * El nombre interno no cambia nunca; lo que se muestra (`label`) se puede editar.
 */
class Roles
{
    /** @return array<string, string> nombre interno => nombre visible, con los de base primero. */
    public static function labels(): array
    {
        $base = config('laia.roles');

        return Role::query()->get(['id', 'name', 'label'])
            ->sortBy(fn (Role $r) => [($i = array_search($r->name, $base, true)) === false ? count($base) : $i, $r->id])
            ->mapWithKeys(fn (Role $r) => [$r->name => $r->label ?: (config('laia.role_labels.'.$r->name) ?? $r->name)])
            ->all();
    }

    public static function label(?string $name): ?string
    {
        return $name === null ? null : (self::labels()[$name] ?? $name);
    }

    /** Todos menos el Desarrollador (sysadmin): son los roles de las personas que forman equipo. @return list<string> */
    public static function staff(): array
    {
        return array_values(array_diff(array_keys(self::labels()), ['sysadmin']));
    }

    /**
     * Roles que `$actor` puede dar. El Desarrollador, cualquiera salvo el suyo (ese se da solo por consola).
     * El resto nunca da el de CEO ni un rol con permisos que no tiene (nadie reparte más acceso del propio).
     *
     * @return list<string>
     */
    public static function assignableBy(User $actor): array
    {
        if ($actor->isSysadmin()) {
            return self::staff();
        }

        $own = $actor->getAllPermissions()->pluck('name')->all();

        return Role::with('permissions')->whereIn('name', array_diff(self::staff(), ['dueno']))->get()
            ->filter(fn (Role $r) => array_diff($r->permissions->pluck('name')->all(), $own) === [])
            ->pluck('name')
            ->sortBy(fn (string $n) => array_search($n, self::staff(), true))
            ->values()->all();
    }
}
