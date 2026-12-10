<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Crear, renombrar y borrar roles. Solo el Desarrollador (sysadmin); los permisos se editan en la matriz. */
class RoleController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'copy_from' => ['nullable', 'string', 'in:'.implode(',', Roles::staff())],
        ]);
        $label = $this->uniqueLabel($data['label']);

        $base = 'rol-'.(Str::slug($label) ?: 'nuevo');
        for ($name = $base, $i = 2; Role::where('name', $name)->exists(); $i++) {
            $name = "{$base}-{$i}";
        }

        $role = Role::create(['name' => $name, 'guard_name' => 'web']);
        $role->forceFill(['label' => $label])->save();
        if (! empty($data['copy_from'])) {
            $role->syncPermissions(Role::findByName($data['copy_from'])->permissions);
        }

        return $this->done($request, "Rol «{$label}» creado.", ['role' => $name, 'label' => $label]);
    }

    public function update(Request $request, string $role): RedirectResponse
    {
        $model = Role::where('name', $role)->firstOrFail();
        $data = $request->validate(['label' => ['required', 'string', 'max:60']]);
        $label = $this->uniqueLabel($data['label'], $model->name);
        $previous = Roles::label($model->name);

        $model->forceFill(['label' => $label])->save();

        return $this->done($request, 'Nombre del rol actualizado.', ['role' => $model->name, 'label' => $label, 'previous' => $previous]);
    }

    public function destroy(Request $request, string $role): RedirectResponse
    {
        $model = Role::where('name', $role)->firstOrFail();
        abort_if(in_array($model->name, config('laia.roles'), true), 422, 'Los roles de base no se pueden borrar (sí cambiarles el nombre).');

        $people = $model->users()->count();
        if ($people > 0) {
            throw ValidationException::withMessages(['role' => "Hay {$people} persona(s) con este rol. Cambialas de rol desde Equipo antes de borrarlo."]);
        }

        $label = Roles::label($model->name);
        $model->delete();

        return $this->done($request, "Rol «{$label}» borrado.", ['role' => $role, 'label' => $label, 'deleted' => true]);
    }

    private function uniqueLabel(string $label, ?string $except = null): string
    {
        $label = Str::squish($label);
        $taken = collect(Roles::labels())->except($except ? [$except] : [])->contains(fn ($l) => mb_strtolower($l) === mb_strtolower($label));

        if ($label === '' || $taken) {
            throw ValidationException::withMessages(['label' => 'Ya hay un rol con ese nombre.']);
        }

        return $label;
    }

    private function done(Request $request, string $message, array $properties): RedirectResponse
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        activity('permissions')->causedBy($request->user())
            ->withProperties(['target' => "role:{$properties['role']}", 'change' => $message, ...$properties])->log('Rol modificado');

        return back()->with('success', $message);
    }
}
