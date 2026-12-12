<?php

use App\Models\Setting;
use App\Support\MailSettings;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;

$adminRoutes = ['/admin/configuracion', '/admin/permisos', '/admin/sistema'];
// Lo que sigue siendo técnico y no se le da al CEO: el estado del sistema (el resto del panel se abrió al CEO, ver CeoAndPresencePermissionsTest).
$technicalRoutes = ['/admin/sistema'];

it('permite al sysadmin entrar a todo el panel', function () use ($adminRoutes) {
    $admin = userWithRole('sysadmin');

    foreach ($adminRoutes as $route) {
        $this->actingAs($admin)->get($route)->assertOk();
    }
});

it('prohíbe todo el panel al empleado', function () use ($adminRoutes) {
    $user = userWithRole('empleado');

    foreach ($adminRoutes as $route) {
        $this->actingAs($user)->get($route)->assertForbidden();
    }

    $this->actingAs($user)->put('/admin/configuracion', ['values' => ['smtp.host' => 'x']])->assertForbidden();
    $this->actingAs($user)->post('/admin/permisos/rol', [
        'role' => 'empleado', 'permission' => 'vault.create', 'enabled' => true,
    ])->assertForbidden();
});

it('prohíbe al CEO lo técnico: estado del sistema y SMTP', function () use ($technicalRoutes) {
    $ceo = userWithRole('dueno');

    foreach ($technicalRoutes as $route) {
        $this->actingAs($ceo)->get($route)->assertForbidden();
    }
    $this->actingAs($ceo)->put('/admin/configuracion', ['values' => ['smtp.host' => 'x']])->assertRedirect();
    expect(Setting::where('key', 'smtp.host')->exists())->toBeFalse();
});

describe('configuración del sistema', function () {
    it('guarda ajustes y los lee con caché', function () {
        $this->actingAs(userWithRole('sysadmin'))
            ->put('/admin/configuracion', ['values' => ['bank.alias' => 'laia.estudio']])
            ->assertRedirect();

        expect(Settings::get('bank.alias'))->toBe('laia.estudio');
    });

    it('guardar el formulario sin cargar SMTP no pisa el correo del entorno', function () {
        config(['mail.mailers.smtp.host' => 'smtp.resend.com', 'mail.from.address' => 'hola@entorno.test']);
        // Lo que manda la pantalla: todos los campos, con su valor por defecto.
        $values = collect(Settings::definitions())->map(fn ($d) => $d['secret'] ? '' : ($d['default'] ?? ''))->all();

        $this->actingAs(userWithRole('sysadmin'))->put('/admin/configuracion', ['values' => $values])->assertRedirect();
        MailSettings::apply();

        expect(config('mail.mailers.smtp.host'))->toBe('smtp.resend.com')
            ->and(config('mail.from.address'))->toBe('hola@entorno.test');
    });

    it('un SMTP sin remitente propio conserva el del entorno', function () {
        config(['mail.from.address' => 'hola@entorno.test']);
        Settings::set('smtp.host', 'smtp.propio.test');

        MailSettings::apply();

        expect(config('mail.mailers.smtp.host'))->toBe('smtp.propio.test')
            ->and(config('mail.from.address'))->toBe('hola@entorno.test');
    });

    it('cifra los secretos en la base de datos', function () {
        Settings::set('smtp.password', 'sk_live_secreta');

        $row = Setting::where('key', 'smtp.password')->first();

        expect($row->value)->not->toBe('sk_live_secreta')
            ->and(Crypt::decryptString($row->value))->toBe('sk_live_secreta')
            ->and(Settings::get('smtp.password'))->toBe('sk_live_secreta');
    });

    it('nunca envía los secretos al navegador', function () {
        Settings::set('smtp.password', 'super-secreto');

        $response = $this->actingAs(userWithRole('sysadmin'))->get('/admin/configuracion');

        expect($response->getContent())->not->toContain('super-secreto');
    });

    it('un secreto vacío no pisa el valor existente', function () {
        Settings::set('smtp.password', 'super-secreto');

        $this->actingAs(userWithRole('sysadmin'))
            ->put('/admin/configuracion', ['values' => ['smtp.password' => '']]);

        expect(Settings::get('smtp.password'))->toBe('super-secreto');
    });

    it('ignora claves desconocidas', function () {
        $this->actingAs(userWithRole('sysadmin'))
            ->put('/admin/configuracion', ['values' => ['inventada.clave' => 'x']])
            ->assertRedirect();

        expect(Setting::where('key', 'inventada.clave')->exists())->toBeFalse();
    });

    it('usa el valor por defecto si no hay nada guardado', function () {
        expect(Settings::get('dunning.reminder_before_days'))->toBe('3');
    });
});

describe('matriz de permisos', function () {
    it('activa y desactiva un permiso para un rol', function () {
        $admin = userWithRole('sysadmin');
        $empleado = userWithRole('empleado');

        expect($empleado->can('vault.create'))->toBeFalse();

        $this->actingAs($admin)->postJson('/admin/permisos/rol', [
            'role' => 'empleado', 'permission' => 'vault.create', 'enabled' => true,
        ])->assertOk();

        expect($empleado->fresh()->can('vault.create'))->toBeTrue();

        $this->actingAs($admin)->postJson('/admin/permisos/rol', [
            'role' => 'empleado', 'permission' => 'vault.create', 'enabled' => false,
        ])->assertOk();

        expect($empleado->fresh()->can('vault.create'))->toBeFalse();
    });

    it('otorga un permiso extra a un usuario puntual', function () {
        $admin = userWithRole('sysadmin');
        $camila = userWithRole('empleado');
        $tomas = userWithRole('empleado');

        $this->actingAs($admin)->postJson("/admin/permisos/usuario/{$camila->id}", [
            'permission' => 'finance.view', 'enabled' => true,
        ])->assertOk();

        expect($camila->fresh()->can('finance.view'))->toBeTrue()
            ->and($tomas->fresh()->can('finance.view'))->toBeFalse();
    });

    it('rechaza permisos y roles inexistentes', function () {
        $admin = userWithRole('sysadmin');

        $this->actingAs($admin)->postJson('/admin/permisos/rol', [
            'role' => 'empleado', 'permission' => 'hackear.todo', 'enabled' => true,
        ])->assertUnprocessable();

        $this->actingAs($admin)->postJson('/admin/permisos/rol', [
            'role' => 'sysadmin', 'permission' => 'vault.view', 'enabled' => false,
        ])->assertUnprocessable();
    });

    it('registra cada cambio en el log de actividad', function () {
        $this->actingAs(userWithRole('sysadmin'))->postJson('/admin/permisos/rol', [
            'role' => 'empleado', 'permission' => 'vault.create', 'enabled' => true,
        ]);

        $this->assertDatabaseHas('activity_log', ['log_name' => 'permissions', 'description' => 'Permiso modificado']);
    });
});

it('el sysadmin pasa cualquier gate sin permisos explícitos', function () {
    expect(userWithRole('sysadmin')->can('vault.view'))->toBeTrue();
});
