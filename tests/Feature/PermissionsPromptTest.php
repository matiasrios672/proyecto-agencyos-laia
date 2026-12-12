<?php

use App\Models\User;
use App\Support\Push;
use Database\Seeders\RolesAndPermissionsSeeder;
use Minishlink\WebPush\VAPID;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('informa a la app si la persona ya comparte su ubicación, para no volver a ofrecerla', function () {
    $user = User::factory()->create();
    $user->assignRole('empleado');

    $this->actingAs($user)->get('/')->assertInertia(fn ($page) => $page->where('auth.user.geo_enabled', false));

    $this->actingAs($user)->putJson('/perfil/ubicacion', ['lat' => -31.74, 'lng' => -60.52, 'timezone' => 'America/Argentina/Cordoba'])->assertOk();

    $this->actingAs($user->fresh())->get('/')->assertInertia(fn ($page) => $page->where('auth.user.geo_enabled', true));
});

it('la notificación de prueba tiene su propio límite: los latidos de presencia no lo gastan', function () {
    $user = User::factory()->create();
    $user->assignRole('empleado');

    foreach (range(1, 6) as $i) {
        $this->actingAs($user)->postJson('/presencia/latido')->assertOk();
    }

    $this->actingAs($user)->postJson('/push/prueba')->assertOk();
});

it('arma y encripta el envío push con la librería instalada (no solo con claves ausentes)', function () {
    $server = VAPID::createVapidKeys();
    $device = VAPID::createVapidKeys(); // una clave P-256 válida, como la que genera el navegador
    config(['push.public_key' => $server['publicKey'], 'push.private_key' => $server['privateKey'], 'push.subject' => 'mailto:test@laia.test']);

    $user = User::factory()->create();
    $endpoint = 'https://127.0.0.1:1/sin-servicio'; // nadie escucha: el envío falla en la red, no antes
    $user->pushSubscriptions()->create([
        'endpoint' => $endpoint, 'endpoint_hash' => hash('sha256', $endpoint),
        'p256dh' => $device['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
    ]);

    expect(Push::send($user, ['title' => 'Prueba'], null, $problems))->toBe(0)
        ->and($problems)->toHaveCount(1)
        ->and($problems[0])->not->toContain('VAPID');
});
