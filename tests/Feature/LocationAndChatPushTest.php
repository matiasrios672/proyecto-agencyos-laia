<?php

use App\Http\Controllers\PresenceController;
use App\Jobs\PushNewMessage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;

it('nombra la ciudad por las coordenadas y no por la zona horaria', function (float $lat, float $lng, string $label) {
    $user = new User;
    $user->forceFill(['geo_lat' => $lat, 'geo_lng' => $lng, 'geo_timezone' => 'America/Argentina/Cordoba']);

    expect(PresenceController::place($user)['label'])->toBe($label);
})->with([
    'Paraná' => [-31.73, -60.52, 'Paraná, Entre Ríos'],
    'Córdoba' => [-31.42, -64.18, 'Córdoba, Córdoba'],
    'Rosario' => [-32.95, -60.65, 'Rosario, Santa Fe'],
]);

it('un mensaje de chat encola el push cuando hay claves', function () {
    Queue::fake([PushNewMessage::class]);
    $keys = VAPID::createVapidKeys();
    config(['push.public_key' => $keys['publicKey'], 'push.private_key' => $keys['privateKey']]);

    $ana = userWithRole('dueno');
    $beto = userWithRole('empleado');
    $id = $this->actingAs($ana)->postJson('/mensajes/api/directa', ['user_id' => $beto->id])->json('conversation.id');
    $this->actingAs($ana)->postJson("/mensajes/api/conversaciones/{$id}/mensajes", ['body' => 'Hola'])->assertCreated();

    Queue::assertPushed(PushNewMessage::class, 1);
});
