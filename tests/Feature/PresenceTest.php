<?php

use App\Support\Audit;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

it('el latido marca a la persona en línea y la lista distingue quién no latió hace poco', function () {
    $yo = userWithRole('empleado', ['name' => 'Yo']);
    $yo->givePermissionTo('employees.presence');
    $reciente = userWithRole('empleado', ['name' => 'Reciente']);
    $viejo = userWithRole('empleado', ['name' => 'Viejo']);
    $reciente->forceFill(['last_seen_at' => now()->subSeconds(30)])->save();
    $viejo->forceFill(['last_seen_at' => now()->subMinutes(10)])->save();

    $res = $this->actingAs($yo)->postJson('/presencia/latido')->assertOk()->json('users');

    $byName = collect($res)->keyBy('name');
    expect($yo->fresh()->last_seen_at)->not->toBeNull()
        ->and($byName['Yo']['online'])->toBeTrue()
        ->and($byName['Reciente']['online'])->toBeTrue()
        ->and($byName['Viejo']['online'])->toBeFalse();
});

it('no lista a quienes están dados de baja y exige sesión', function () {
    $this->postJson('/presencia/latido')->assertUnauthorized();

    $yo = userWithRole('empleado');
    $yo->givePermissionTo('employees.presence');
    userWithRole('empleado', ['name' => 'De baja', 'is_active' => false]);

    expect(collect($this->actingAs($yo)->getJson('/presencia')->json('users'))->pluck('name'))->not->toContain('De baja');
});

it('el latido no queda en la auditoría de datos y al salir se pasa a desconectado', function () {
    $yo = userWithRole('empleado');

    $before = Activity::count();
    $this->actingAs($yo)->postJson('/presencia/latido')->assertOk();
    expect(Activity::count())->toBe($before);

    $this->actingAs($yo)->post('/logout');
    expect($yo->fresh()->last_seen_at)->toBeNull();
});

it('distingue activo, ausente y desconectado según la interacción real', function () {
    $yo = userWithRole('empleado');
    $yo->givePermissionTo('employees.presence');
    $activo = userWithRole('empleado', ['name' => 'Activo']);
    $ausente = userWithRole('empleado', ['name' => 'Ausente']);
    $fantasma = userWithRole('empleado', ['name' => 'Fantasma']);
    $activo->forceFill(['last_seen_at' => now()->subSeconds(20), 'last_active_at' => now()->subSeconds(30)])->save();
    $ausente->forceFill(['last_seen_at' => now()->subSeconds(20), 'last_active_at' => now()->subMinutes(20)])->save();
    $fantasma->forceFill(['last_seen_at' => now()->subMinutes(6), 'last_active_at' => now()->subMinutes(6)])->save();

    $states = collect($this->actingAs($yo)->postJson('/presencia/latido', ['active' => true])->json('users'))->pluck('state', 'name');

    expect($states['Activo'])->toBe('active')->and($states['Ausente'])->toBe('away')->and($states['Fantasma'])->toBe('offline');
});

it('un latido sin interacción (pestaña en segundo plano) deja a la persona ausente, no activa', function () {
    $yo = userWithRole('empleado', ['name' => 'Yo']);
    $this->actingAs($yo)->postJson('/presencia/latido', ['active' => true])->assertOk();
    $yo->forceFill(['last_active_at' => now()->subMinutes(10)])->save();

    $state = collect($this->actingAs($yo)->postJson('/presencia/latido', ['active' => false])->json('users'))->firstWhere('name', 'Yo')['state'];
    expect($state)->toBe('away');
});

it('cerrar la pestaña desconecta al instante', function () {
    $yo = userWithRole('empleado');
    $otra = userWithRole('empleado', ['name' => 'Otra']);
    $otra->givePermissionTo('employees.presence');
    $this->actingAs($yo)->postJson('/presencia/latido', ['active' => true]);
    expect($yo->fresh()->last_seen_at)->not->toBeNull();

    $this->actingAs($yo)->postJson('/presencia/salida')->assertOk();
    $state = collect($this->actingAs($otra)->getJson('/presencia')->json('users'))->firstWhere('id', $yo->id)['state'];
    expect($state)->toBe('offline');
});

it('la ubicación es opcional, se guarda redondeada y solo la ve quien tiene employees.presence y la propia persona', function () {
    $emp = userWithRole('empleado', ['name' => 'Emp']);
    $otro = userWithRole('empleado', ['name' => 'Otro']);
    $dueno = userWithRole('dueno');
    $dueno->givePermissionTo('employees.presence');

    $this->actingAs($emp)->putJson('/perfil/ubicacion', ['lat' => -32.889458, 'lng' => -68.845839, 'timezone' => 'America/Argentina/Mendoza'])->assertOk();
    expect((float) $emp->fresh()->geo_lat)->toBe(-32.89)->and((float) $emp->fresh()->geo_lng)->toBe(-68.85);

    $loc = fn ($viewer) => collect($this->actingAs($viewer)->getJson('/presencia')->json('users'))->firstWhere('id', $emp->id)['location'] ?? null;
    expect($loc($dueno)['label'])->toContain('Mendoza')->and($loc($emp)['label'])->toContain('Mendoza')->and($loc($otro))->toBeNull();

    $this->actingAs($emp)->deleteJson('/perfil/ubicacion')->assertOk();
    expect($emp->fresh()->geo_lat)->toBeNull()->and($loc($dueno))->toBeNull();
});

it('acepta zonas horarias con alias que reporta el navegador', function () {
    $emp = userWithRole('empleado');
    $this->actingAs($emp)->putJson('/perfil/ubicacion', ['lat' => -32.88, 'lng' => -68.84, 'timezone' => 'America/Mendoza'])->assertOk();
});

it('rechaza ubicaciones inválidas', function () {
    $emp = userWithRole('empleado');
    $this->actingAs($emp)->putJson('/perfil/ubicacion', ['lat' => 200, 'lng' => 0, 'timezone' => 'America/Argentina/Mendoza'])->assertUnprocessable();
    $this->actingAs($emp)->putJson('/perfil/ubicacion', ['lat' => 1, 'lng' => 1, 'timezone' => 'Marte/Olympus'])->assertUnprocessable();
});

it('la autorización de canales en tiempo real no llena la auditoría', function () {
    expect(Audit::shouldLog(Request::create('/broadcasting/auth', 'POST')))->toBeFalse();
});

it('el CEO ve la presencia del equipo pero nunca la del Desarrollador', function () {
    $ceo = userWithRole('dueno', ['name' => 'CEO']);
    $dev = userWithRole('sysadmin', ['name' => 'Dev', 'last_seen_at' => now()]);
    userWithRole('empleado', ['name' => 'Camila', 'last_seen_at' => now()]);

    $res = $this->actingAs($ceo)->getJson('/presencia')->assertOk();

    expect($res->json('can_see_team'))->toBeTrue()
        ->and(collect($res->json('users'))->pluck('name')->all())->toContain('Camila')->not->toContain('Dev');

    // El Desarrollador sí se ve a sí mismo y al resto.
    expect(collect($this->actingAs($dev)->getJson('/presencia')->json('users'))->pluck('name')->all())->toContain('CEO', 'Dev', 'Camila');
});

it('aunque se le delegue presencia a un empleado, el Desarrollador sigue oculto', function () {
    $emp = userWithRole('empleado');
    $emp->givePermissionTo('employees.presence');
    userWithRole('sysadmin', ['name' => 'Dev']);

    expect(collect($this->actingAs($emp)->getJson('/presencia')->json('users'))->pluck('name')->all())->not->toContain('Dev');
});

it('agency:recover-access restablece el 2FA y genera una clave temporal, y queda auditado', function () {
    $ceo = userWithRole('dueno');
    $ceo->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();

    $this->artisan('agency:recover-access', ['email' => $ceo->email, '--reset-2fa' => true, '--new-password' => true])->assertSuccessful();

    $ceo->refresh();
    expect($ceo->hasTwoFactorEnabled())->toBeFalse()->and($ceo->must_change_password)->toBeTrue();
    $this->assertDatabaseHas('activity_log', ['log_name' => 'security', 'subject_id' => $ceo->id]);

    $this->artisan('agency:recover-access', ['email' => 'nadie@x.test', '--reset-2fa' => true])->assertFailed();
    $this->artisan('agency:recover-access', ['email' => $ceo->email])->assertFailed();
});
