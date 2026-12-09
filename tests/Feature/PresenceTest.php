<?php

use Spatie\Activitylog\Models\Activity;

it('el latido marca a la persona en línea y la lista distingue quién no latió hace poco', function () {
    $yo = userWithRole('empleado', ['name' => 'Yo']);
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
