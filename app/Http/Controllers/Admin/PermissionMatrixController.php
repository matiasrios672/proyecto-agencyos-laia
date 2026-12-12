<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionMatrixController extends Controller
{
    public function index(): Response
    {
        $roles = Role::with('permissions')->whereIn('name', Roles::staff())->get()
            ->sortBy(fn (Role $r) => array_search($r->name, Roles::staff(), true))
            ->mapWithKeys(fn (Role $r) => [$r->name => $r->permissions->pluck('name')->all()]);

        $actor = request()->user();
        $users = User::with(['roles', 'permissions'])->orderBy('name')->get()
            ->reject(fn (User $u) => $u->isSysadmin() || $u->is($actor) || ! $u->manageableBy($actor))
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'role' => $u->roleName(),
                // Solo permisos asignados directamente (overrides sobre el rol).
                'direct' => $u->permissions->pluck('name')->all(),
                'inherited' => $u->getPermissionsViaRoles()->pluck('name')->all(),
            ])->values();

        return Inertia::render('Admin/Permissions', [
            'catalog' => config('laia.permissions'),
            'roles' => $roles,
            'roleLabels' => Roles::labels(),
            'baseRoles' => config('laia.roles'),
            'users' => $users,
            'dependencies' => config('laia.dependencies'),
            'presets' => collect(config('laia.presets'))->map(fn (array $p, string $key) => ['key' => $key] + $p)->values(),
            'history' => $this->history(),
            // Quien no es Desarrollador solo reparte (o quita) los permisos que él mismo tiene, y no toca el rol del CEO.
            'grantable' => $this->grantable($actor),
            'lockedRoles' => $actor->isSysadmin() ? [] : ['dueno'],
        ]);
    }

    public function toggleRole(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(Roles::staff())],
            'permission' => ['required', Rule::in($this->allPermissions())],
            'enabled' => ['required', 'boolean'],
        ]);

        $this->guardRole($request, $data['role'], [$data['permission']]);

        $role = Role::findByName($data['role']);
        $data['enabled'] ? $role->givePermissionTo($data['permission']) : $role->revokePermissionTo($data['permission']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->audit($request, "role:{$data['role']}", $data);

        return response()->json(['ok' => true]);
    }

    /** Da o quita de una vez todos los permisos de un grupo (por ejemplo, todo Leads) a un rol. */
    public function toggleRoleGroup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(Roles::staff())],
            'group' => ['required', Rule::in(array_keys(config('laia.permissions')))],
            'enabled' => ['required', 'boolean'],
        ]);

        $permissions = array_keys(config('laia.permissions')[$data['group']]);
        $this->guardRole($request, $data['role'], $permissions);

        $role = Role::findByName($data['role']);
        $data['enabled'] ? $role->givePermissionTo($permissions) : $role->revokePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->audit($request, "role:{$data['role']}", ['group' => $data['group'], 'enabled' => $data['enabled'], 'permissions' => $permissions]);

        return response()->json(['ok' => true, 'permissions' => $permissions]);
    }

    public function toggleUser(Request $request, User $user): JsonResponse
    {
        abort_if($user->isSysadmin(), 422, 'El sysadmin siempre tiene acceso total.');

        $data = Validator::make($request->all(), [
            'permission' => ['required', Rule::in($this->allPermissions())],
            'enabled' => ['required', 'boolean'],
        ])->validate();
        $this->guardUser($request, $user, [$data['permission']]);

        $data['enabled'] ? $user->givePermissionTo($data['permission']) : $user->revokePermissionTo($data['permission']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->audit($request, "user:{$user->id}", $data);

        return response()->json(['ok' => true]);
    }

    /** Aplica una plantilla por puesto a una persona: suma permisos directos, sin quitar ninguno. */
    public function applyPreset(Request $request, User $user): JsonResponse
    {
        abort_if($user->isSysadmin(), 422, 'El sysadmin siempre tiene acceso total.');

        $data = $request->validate(['preset' => ['required', Rule::in(array_keys(config('laia.presets')))]]);
        $permissions = config('laia.presets')[$data['preset']]['permissions'];
        $this->guardUser($request, $user, $permissions);

        // Lo que ya le da el rol no se duplica como permiso directo.
        $inherited = $user->getPermissionsViaRoles()->pluck('name')->all();
        $user->givePermissionTo(array_values(array_diff($permissions, $inherited)));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->audit($request, "user:{$user->id}", ['preset' => $data['preset'], 'permissions' => $permissions]);

        return response()->json(['ok' => true, 'direct' => $user->fresh()->permissions->pluck('name')->all()]);
    }

    /** Últimos cambios de permisos, en una frase legible. @return list<array{id:int,text:string,by:string|null,at:string}> */
    private function history(): array
    {
        $labels = Roles::labels();
        $names = User::withTrashed()->pluck('name', 'id');
        $catalog = collect(config('laia.permissions'))->flatMap(fn ($g) => $g)->all();

        return Activity::with('causer:id,name')->where('log_name', 'permissions')->latest('id')->limit(15)->get()
            ->map(function (Activity $a) use ($labels, $names, $catalog) {
                $p = $a->properties;
                [$kind, $id] = array_pad(explode(':', (string) $p->get('target'), 2), 2, null);
                $who = $kind === 'role' ? 'el rol '.($labels[$id] ?? $id) : ($names[(int) $id] ?? 'una persona');
                $action = isset($p['change']) ? rtrim(lcfirst((string) $p['change']), '.')
                    : (isset($p['preset']) ? 'aplicó la plantilla «'.(config("laia.presets.{$p['preset']}.label") ?? $p['preset'])."» a {$who}"
                    : (isset($p['group']) ? ($p['enabled'] ? 'activó' : 'quitó')." el grupo {$p['group']} ".($p['enabled'] ? 'a ' : 'de ').$who
                    : (($p['enabled'] ?? false) ? 'activó' : 'quitó').' «'.($catalog[$p['permission'] ?? ''] ?? ($p['permission'] ?? '?')).'» '.(($p['enabled'] ?? false) ? 'a ' : 'de ').$who));

                return ['id' => $a->id, 'text' => $action, 'by' => $a->causer?->name, 'at' => $a->created_at?->toIso8601String()];
            })->all();
    }

    /** Permisos que `$actor` puede dar o quitar: todos para el Desarrollador; para el resto, solo los que él tiene. @return list<string> */
    private function grantable(User $actor): array
    {
        return $actor->isSysadmin()
            ? $this->allPermissions()
            : array_values(array_intersect($this->allPermissions(), $actor->getAllPermissions()->pluck('name')->all()));
    }

    /** @param list<string> $permissions */
    private function guardRole(Request $request, string $role, array $permissions): void
    {
        $actor = $request->user();
        if ($actor->isSysadmin()) {
            return;
        }
        abort_if($role === 'dueno', 403, 'El rol de CEO solo lo modifica el Desarrollador.');
        abort_if(array_diff($permissions, $this->grantable($actor)) !== [], 403, 'No podés dar ni quitar permisos que vos no tenés.');
    }

    /** @param list<string> $permissions */
    private function guardUser(Request $request, User $target, array $permissions): void
    {
        $actor = $request->user();
        if ($actor->isSysadmin()) {
            return;
        }
        abort_if($target->is($actor) || ! $target->manageableBy($actor), 403, 'No podés cambiar los permisos de esta persona.');
        abort_if(array_diff($permissions, $this->grantable($actor)) !== [], 403, 'No podés dar ni quitar permisos que vos no tenés.');
    }

    /** @return list<string> */
    private function allPermissions(): array
    {
        return collect(config('laia.permissions'))->flatMap(fn ($g) => array_keys($g))->values()->all();
    }

    private function audit(Request $request, string $target, array $data): void
    {
        activity('permissions')->causedBy($request->user())
            ->withProperties(['target' => $target, ...$data])
            ->log('Permiso modificado');
    }
}
