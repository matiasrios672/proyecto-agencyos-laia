<?php

use App\Models\Client;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

function auditAdmin(): User
{
    return userWithRole('sysadmin');
}

it('registra cada acción que cambia datos, con quién y con qué datos, sin guardar contraseñas', function () {
    $admin = auditAdmin();
    $this->actingAs($admin)->put('/perfil', ['name' => 'Nuevo Nombre', 'email' => $admin->email]);

    $this->actingAs($admin)->post('/equipo/cuenta-temporal', [
        'name' => 'Ana Prueba', 'email' => 'ana@laia.test', 'job_title' => 'CM', 'role' => 'empleado',
    ])->assertOk();

    $http = Activity::where('log_name', 'http')->where('causer_id', $admin->id)->latest('id')->first();
    expect($http)->not->toBeNull()
        ->and($http->properties['method'])->toBe('POST')
        ->and($http->properties['path'])->toBe('/equipo/cuenta-temporal')
        ->and($http->properties['input']['email'])->toBe('ana@laia.test')
        ->and($http->properties)->toHaveKey('ip');
});

it('guarda el antes y el después de los datos y nunca las contraseñas', function () {
    $admin = auditAdmin();
    $this->actingAs($admin);
    $client = Client::factory()->create(['business_name' => 'Cliente Uno']);
    $client->update(['business_name' => 'Cliente Dos']);

    $log = Activity::where('subject_type', Client::class)->where('subject_id', $client->id)->where('event', 'updated')->first();
    expect($log->causer_id)->toBe($admin->id)
        ->and($log->properties['old']['business_name'])->toBe('Cliente Uno')
        ->and($log->properties['attributes']['business_name'])->toBe('Cliente Dos');

    $user = User::factory()->create();
    $user->update(['password' => 'otra-clave-123', 'name' => 'Cambiado']);
    $uLog = Activity::where('subject_type', User::class)->where('subject_id', $user->id)->where('event', 'updated')->latest('id')->first();
    expect(json_encode($uLog->properties))->not->toContain('"password"')->not->toContain('otra-clave-123');
});

it('registra ingresos fallidos y exitosos', function () {
    $u = User::factory()->create(['password' => 'clave-correcta-1']);

    $this->post('/login', ['email' => $u->email, 'password' => 'mala'])->assertSessionHasErrors('email');
    expect(Activity::where('event', 'login_failed')->count())->toBe(1);

    $this->post('/login', ['email' => $u->email, 'password' => 'clave-correcta-1']);
    expect(Activity::where('event', 'login')->where('causer_id', $u->id)->count())->toBe(1);
});

it('la pantalla de auditoría filtra y solo la ve quien tiene permiso', function () {
    $admin = auditAdmin();
    $this->actingAs($admin)->post('/equipo/cuenta-temporal', ['name' => 'Zoe Busca', 'email' => 'zoe@laia.test', 'role' => 'empleado']);

    $this->actingAs($admin)->get('/admin/auditoria?q=zoe@laia.test')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/Audit')->where('entries.total', fn ($t) => $t >= 1));

    $this->actingAs($admin)->get('/admin/auditoria?q=no-existe-xyz')
        ->assertInertia(fn ($page) => $page->where('entries.total', 0));

    $this->actingAs($admin)->get('/admin/auditoria/exportar')->assertOk()->assertDownload();

    $emp = userWithRole('empleado');
    $this->actingAs($emp)->get('/admin/auditoria')->assertForbidden();
    // El CEO ve la auditoría (decisión de la dueña: acceso a todo lo no técnico).
    $dueno = userWithRole('dueno');
    $this->actingAs($dueno)->get('/admin/auditoria')->assertOk();
});
