<?php

use App\Support\Roles;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->dev = userWithRole('sysadmin');
    $this->ceo = userWithRole('dueno');
});

function crearRol(string $label, ?string $copiarDe = 'empleado'): string
{
    test()->actingAs(test()->dev)->post('/admin/roles', ['label' => $label, 'copy_from' => $copiarDe])->assertSessionHasNoErrors();

    return array_search($label, Roles::labels(), true);
}

it('muestra los nombres Desarrollador, CEO y Empleado y deja cambiarlos', function () {
    expect(array_values(Roles::labels()))->toBe(['Desarrollador', 'CEO', 'Empleado']);

    $this->actingAs($this->dev)->put('/admin/roles/dueno', ['label' => 'Directora'])->assertSessionHasNoErrors();

    expect(Roles::label('dueno'))->toBe('Directora');
});

it('crea un rol copiando permisos y lo asigna; la persona sigue contando como equipo', function () {
    $rol = crearRol('Diseñador');
    expect(Role::findByName($rol)->permissions()->count())->toBe(Role::findByName('empleado')->permissions()->count());

    $persona = userWithRole('empleado');
    $this->actingAs($this->ceo)->put("/equipo/{$persona->id}", ['name' => $persona->name, 'role' => $rol])->assertSessionHasNoErrors();

    expect($persona->fresh()->roleName())->toBe($rol);
    $this->actingAs($this->dev)->get('/equipo')->assertInertia(fn ($p) => $p->where('employees', fn ($e) => collect($e)->contains(fn ($x) => $x['id'] === $persona->id && $x['role_label'] === 'Diseñador')));
});

it('el Desarrollador y el CEO administran roles, y no se borran los de base ni los que tienen gente', function () {
    $this->actingAs(userWithRole('empleado'))->post('/admin/roles', ['label' => 'Otro'])->assertForbidden();
    $this->actingAs($this->dev)->delete('/admin/roles/empleado')->assertStatus(422);
    $this->actingAs($this->dev)->post('/admin/roles', ['label' => 'ceo'])->assertSessionHasErrors('label');

    $rol = crearRol('Editor');
    userWithRole($rol);
    $this->actingAs($this->dev)->delete("/admin/roles/{$rol}")->assertSessionHasErrors('role');
});

it('nadie reparte más acceso del que tiene ni se cambia el rol a sí mismo', function () {
    $poderoso = crearRol('Finanzas total', 'dueno');
    $rrhh = userWithRole('empleado');
    $rrhh->givePermissionTo(['employees.view', 'employees.edit', 'employees.security']);
    $otro = userWithRole('empleado');
    $jefe = userWithRole($poderoso);

    $this->actingAs($rrhh)->put("/equipo/{$otro->id}", ['name' => $otro->name, 'role' => $poderoso])->assertSessionHasErrors('role');
    $this->actingAs($rrhh)->put("/equipo/{$otro->id}", ['name' => $otro->name, 'role' => 'dueno'])->assertSessionHasErrors('role');
    $this->actingAs($rrhh)->post("/equipo/{$jefe->id}/clave", ['mode' => 'generate'])->assertForbidden();

    $nuevo = crearRol('Pasante', null);
    $this->actingAs($rrhh)->put("/equipo/{$rrhh->id}", ['name' => $rrhh->name, 'role' => $nuevo])->assertStatus(422);
});
