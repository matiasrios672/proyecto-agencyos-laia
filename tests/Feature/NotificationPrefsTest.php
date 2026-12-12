<?php

use App\Models\Client;
use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\KanbanColumn;
use App\Models\Lead;
use App\Models\MailTemplate;
use App\Models\PushSubscription;
use App\Notifications\CardAssigned;
use App\Notifications\LeadFollowUpDue;
use App\Notifications\RecoveryCodeUsed;
use App\Notifications\TwoFactorWasReset;
use App\Support\NotificationPrefs;
use App\Support\Push;

beforeEach(function () {
    $this->emp = userWithRole('empleado');
});

function cardNotice(): CardAssigned
{
    $client = Client::factory()->create();
    $board = KanbanBoard::create(['client_id' => $client->id, 'name' => 'Tablero']);
    $col = KanbanColumn::create(['board_id' => $board->id, 'key' => 'hacer', 'name' => 'Hacer', 'position' => 0]);
    $card = KanbanCard::create(['board_id' => $board->id, 'column_id' => $col->id, 'title' => 'Logo', 'priority' => 'media', 'position' => 0]);

    return new CardAssigned($card, $client, 'Ana');
}

it('por defecto todo está activado en todos los canales', function () {
    $m = NotificationPrefs::matrix($this->emp);
    foreach (['bell', 'push', 'mail'] as $ch) {
        expect($m[$ch])->toBe(['tareas' => true, 'mensajes' => true, 'finanzas' => true, 'leads' => true, 'resumen' => true]);
    }
});

it('la campana respeta la preferencia por categoría', function () {
    $this->emp->notify(cardNotice());
    expect($this->emp->notifications()->count())->toBe(1);

    $this->actingAs($this->emp)->putJson('/perfil/avisos', ['bell' => ['tareas' => false]])->assertOk();
    $this->emp->refresh()->notify(cardNotice());
    expect($this->emp->notifications()->count())->toBe(1);

    // otra categoría sigue llegando
    $this->emp->notify(new LeadFollowUpDue(Lead::create(['name' => 'Vivero', 'email' => 'a@vivero.test'])));
    expect($this->emp->notifications()->count())->toBe(2);
});

it('el correo respeta la preferencia por categoría pero seguridad siempre sale', function () {
    MailTemplate::updateOrCreate(['key' => 'assignment.card'], ['enabled' => true, 'subject' => 's', 'body' => 'b']);
    expect(cardNotice()->via($this->emp))->toContain('mail');

    $this->emp->forceFill(['notification_prefs' => ['mail' => ['tareas' => false]]])->save();
    expect(cardNotice()->via($this->emp))->not->toContain('mail')->toContain('database');

    $this->emp->forceFill(['notification_prefs' => ['mail' => ['tareas' => false], 'bell' => ['tareas' => false]]])->save();
    expect((new RecoveryCodeUsed(2))->via($this->emp))->toContain('mail', 'database')
        ->and((new TwoFactorWasReset('Ana'))->via($this->emp))->toContain('mail');
    $this->emp->notify(new RecoveryCodeUsed(2));
    expect($this->emp->notifications()->count())->toBe(1);
});

it('el push respeta su preferencia y es independiente de la campana', function () {
    PushSubscription::create(['user_id' => $this->emp->id, 'endpoint' => 'https://push.example.com/e', 'endpoint_hash' => hash('sha256', 'https://push.example.com/e'), 'p256dh' => 'a', 'auth' => 'b']);
    $this->emp->forceFill(['notification_prefs' => ['push' => ['tareas' => false], 'bell' => ['mensajes' => false]]])->save();

    expect(Push::wants($this->emp, 'tareas'))->toBeFalse()
        ->and(Push::wants($this->emp, 'mensajes'))->toBeTrue()
        ->and(NotificationPrefs::wants($this->emp, 'mensajes', 'bell'))->toBeFalse()
        ->and(Push::send($this->emp, ['title' => 'x'], 'tareas'))->toBe(0);
});

it('seguridad no se puede apagar en ningún canal', function () {
    $this->emp->forceFill(['notification_prefs' => ['bell' => [], 'push' => [], 'mail' => []]])->save();
    foreach (['bell', 'push', 'mail'] as $ch) {
        expect(NotificationPrefs::wants($this->emp, null, $ch))->toBeTrue();
    }
    $this->actingAs($this->emp)->putJson('/perfil/avisos', ['mail' => ['seguridad' => false]])->assertUnprocessable();
});

it('valida el endpoint de avisos', function () {
    $this->putJson('/perfil/avisos', [])->assertUnauthorized();
    $this->actingAs($this->emp)->putJson('/perfil/avisos', ['sms' => ['tareas' => false]])->assertOk(); // canal desconocido se ignora
    $this->actingAs($this->emp)->putJson('/perfil/avisos', ['bell' => ['inventada' => false]])->assertUnprocessable();
    $this->actingAs($this->emp)->putJson('/perfil/avisos', ['bell' => ['tareas' => 'quizas']])->assertUnprocessable();

    $this->actingAs($this->emp)->putJson('/perfil/avisos', ['mail' => ['leads' => false], 'push' => ['finanzas' => false]])
        ->assertOk()->assertJsonPath('prefs.mail.leads', false)->assertJsonPath('prefs.push.finanzas', false)->assertJsonPath('prefs.bell.leads', true);
});

it('el Perfil recibe las preferencias por props', function () {
    $this->actingAs($this->emp)->get('/perfil')->assertInertia(fn ($p) => $p
        ->component('Profile/Edit')
        ->where('notices.prefs.bell.tareas', true)
        ->has('notices.categories', 5));
});
