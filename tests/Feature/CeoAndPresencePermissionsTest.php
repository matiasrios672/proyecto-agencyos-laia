<?php

use App\Models\User;
use App\Support\Settings;
use Spatie\Permission\Models\Permission;

it('solo ve el estado del equipo quien tiene employees.presence; el resto recibe únicamente el suyo', function () {
    $yo = userWithRole('empleado', ['name' => 'Yo']);
    userWithRole('empleado', ['name' => 'Otro'])->forceFill(['last_seen_at' => now()])->save();

    $res = $this->actingAs($yo)->postJson('/presencia/latido')->assertOk();
    expect($res->json('can_see_team'))->toBeFalse()
        ->and(collect($res->json('users'))->pluck('name')->all())->toBe(['Yo']);

    $yo->givePermissionTo('employees.presence');
    $res = $this->actingAs($yo->fresh())->postJson('/presencia/latido')->assertOk();
    expect($res->json('can_see_team'))->toBeTrue()
        ->and(collect($res->json('users'))->pluck('name'))->toContain('Otro');
});

it('el CEO no ve el estado del equipo por defecto, y el Desarrollador sí', function () {
    userWithRole('empleado', ['name' => 'Otro']);

    $ceo = userWithRole('dueno');
    expect($this->actingAs($ceo)->getJson('/presencia')->json('can_see_team'))->toBeFalse();

    $dev = userWithRole('sysadmin');
    expect($this->actingAs($dev)->getJson('/presencia')->json('can_see_team'))->toBeTrue();
});

it('el CEO no ve la ubicación del equipo sin el permiso', function () {
    $otro = userWithRole('empleado', ['geo_enabled' => true, 'geo_lat' => -31.73, 'geo_lng' => -60.52, 'geo_timezone' => 'America/Argentina/Cordoba']);
    $ceo = userWithRole('dueno');

    expect($this->actingAs($ceo)->getJson('/presencia')->json('users'))->toHaveCount(1);

    $ceo->givePermissionTo('employees.presence');
    $users = collect($this->actingAs($ceo->fresh())->getJson('/presencia')->json('users'))->keyBy('id');
    expect($users[$otro->id]['location'])->not->toBeNull();
});

it('el CEO entra a permisos, auditoría, plantillas y configuración, pero no al estado del sistema', function () {
    $ceo = userWithRole('dueno');

    foreach (['/admin/permisos', '/admin/auditoria', '/admin/correos', '/admin/configuracion'] as $url) {
        $this->actingAs($ceo)->get($url)->assertOk();
    }
    $this->actingAs($ceo)->get('/admin/sistema')->assertForbidden();
});

it('un empleado no entra a nada de administración', function () {
    $emp = userWithRole('empleado');

    foreach (['/admin/permisos', '/admin/configuracion', '/admin/auditoria', '/admin/sistema', '/admin/correos'] as $url) {
        $this->actingAs($emp)->get($url)->assertForbidden();
    }
    $this->actingAs($emp)->postJson('/admin/roles', ['label' => 'X'])->assertForbidden();
});

it('el CEO no ve ni edita SMTP ni la seguridad técnica en Configuración', function () {
    $ceo = userWithRole('dueno');

    $groups = $this->actingAs($ceo)->get('/admin/configuracion')->viewData('page')['props']['groups'] ?? [];
    expect(array_keys($groups))->not->toContain('Correo (SMTP)')->not->toContain('Seguridad')->toContain('Marca y contacto (correos)');

    $this->actingAs($ceo)->put('/admin/configuracion', ['values' => ['smtp.host' => 'evil.example', 'brand.phone' => '+54 11 1']])->assertRedirect();
    expect(Settings::get('smtp.host'))->not->toBe('evil.example')
        ->and(Settings::get('brand.phone'))->toBe('+54 11 1');

    $dev = userWithRole('sysadmin');
    expect(array_keys($this->actingAs($dev)->get('/admin/configuracion')->viewData('page')['props']['groups']))->toContain('Correo (SMTP)');
});

it('el CEO solo reparte permisos que tiene y no toca el rol de CEO', function () {
    $ceo = userWithRole('dueno');
    $emp = userWithRole('empleado');

    // employees.presence no lo tiene el CEO: no lo puede dar a nadie, ni a un rol ni a una persona.
    $this->actingAs($ceo)->postJson("/admin/permisos/usuario/{$emp->id}", ['permission' => 'employees.presence', 'enabled' => true])->assertForbidden();
    $this->actingAs($ceo)->postJson('/admin/permisos/rol', ['role' => 'empleado', 'permission' => 'employees.presence', 'enabled' => true])->assertForbidden();
    $this->actingAs($ceo)->postJson('/admin/permisos/rol/grupo', ['role' => 'empleado', 'group' => 'Equipo', 'enabled' => true])->assertForbidden();
    expect($emp->fresh()->can('employees.presence'))->toBeFalse();

    // Lo que sí tiene, lo puede dar.
    $this->actingAs($ceo)->postJson("/admin/permisos/usuario/{$emp->id}", ['permission' => 'leads.view', 'enabled' => true])->assertOk();
    expect($emp->fresh()->can('leads.view'))->toBeTrue();

    // No modifica el rol de CEO ni el del Desarrollador.
    $this->actingAs($ceo)->postJson('/admin/permisos/rol', ['role' => 'dueno', 'permission' => 'leads.view', 'enabled' => false])->assertForbidden();
    $this->actingAs($ceo)->putJson('/admin/roles/sysadmin', ['label' => 'Otro'])->assertForbidden();
    $this->actingAs($ceo)->putJson('/admin/roles/dueno', ['label' => 'Jefe'])->assertForbidden();
});

it('el CEO no puede cambiar permisos de otro CEO ni de sí mismo', function () {
    $ceo = userWithRole('dueno');
    $otro = userWithRole('dueno');

    $this->actingAs($ceo)->postJson("/admin/permisos/usuario/{$otro->id}", ['permission' => 'leads.view', 'enabled' => false])->assertForbidden();
    $this->actingAs($ceo)->postJson("/admin/permisos/usuario/{$ceo->id}", ['permission' => 'leads.view', 'enabled' => false])->assertForbidden();
});

it('el Desarrollador sí puede dar employees.presence y la matriz le marca todo como asignable', function () {
    $dev = userWithRole('sysadmin');
    $ceo = userWithRole('dueno');

    $this->actingAs($dev)->postJson("/admin/permisos/usuario/{$ceo->id}", ['permission' => 'employees.presence', 'enabled' => true])->assertOk();
    expect($ceo->fresh()->can('employees.presence'))->toBeTrue();

    $props = $this->actingAs($dev)->get('/admin/permisos')->viewData('page')['props'];
    expect($props['grantable'])->toContain('employees.presence')->and($props['lockedRoles'])->toBe([]);

    $ceoProps = $this->actingAs(userWithRole('dueno'))->get('/admin/permisos')->viewData('page')['props'];
    expect($ceoProps['grantable'])->not->toContain('employees.presence')->and($ceoProps['lockedRoles'])->toBe(['dueno']);
});

it('la migración deja los permisos nuevos creados', function () {
    foreach (['employees.presence', 'admin.permissions', 'admin.settings'] as $name) {
        expect(Permission::where('name', $name)->exists())->toBeTrue();
    }
    expect(User::factory()->make())->not->toBeNull();
});
