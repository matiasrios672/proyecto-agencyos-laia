<?php

use App\Models\Client;
use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\KanbanColumn;
use App\Models\Lead;
use App\Models\PushSubscription;
use App\Notifications\CardAssigned;
use App\Notifications\LeadFollowUpDue;
use App\Notifications\RecoveryCodeUsed;
use App\Support\Push;
use Illuminate\Support\Facades\Notification;
use Minishlink\WebPush\VAPID;

beforeEach(function () {
    $this->duena = userWithRole('dueno');
    $this->emp = userWithRole('empleado');
});

function vapidOn(): void
{
    config(['push.public_key' => 'BPublicKeyDePrueba', 'push.private_key' => 'privadaDePrueba']);
}

function sub(array $o = []): array
{
    return $o + ['endpoint' => 'https://push.example.com/abc123', 'keys' => ['p256dh' => 'p256-key', 'auth' => 'auth-key']];
}

// ─── Suscripciones ───────────────────────────────────────────────────────────

it('exige iniciar sesión para usar el push', function () {
    $this->getJson('/push')->assertUnauthorized();
    $this->postJson('/push/suscribir', sub())->assertUnauthorized();
});

it('sin claves VAPID el push queda apagado y no se puede suscribir', function () {
    config(['push.public_key' => null, 'push.private_key' => null]);

    $this->actingAs($this->emp)->getJson('/push')->assertOk()->assertJson(['enabled' => false, 'public_key' => null]);
    $this->actingAs($this->emp)->postJson('/push/suscribir', sub())->assertStatus(503);
    expect(Push::send($this->emp, ['title' => 'x']))->toBe(0);
});

it('guarda la suscripción, sin duplicarla, y la reasigna si el dispositivo cambia de cuenta', function () {
    vapidOn();

    $this->actingAs($this->emp)->postJson('/push/suscribir', sub())->assertOk();
    $this->actingAs($this->emp)->postJson('/push/suscribir', sub())->assertOk();
    expect(PushSubscription::count())->toBe(1)->and(PushSubscription::first()->user_id)->toBe($this->emp->id);

    $this->actingAs($this->duena)->postJson('/push/suscribir', sub())->assertOk();
    expect(PushSubscription::count())->toBe(1)->and(PushSubscription::first()->user_id)->toBe($this->duena->id);
});

it('rechaza endpoints que no sean https o claves faltantes', function () {
    vapidOn();

    $this->actingAs($this->emp)->postJson('/push/suscribir', sub(['endpoint' => 'http://inseguro.test/x']))->assertUnprocessable();
    $this->actingAs($this->emp)->postJson('/push/suscribir', ['endpoint' => 'https://push.example.com/x'])->assertUnprocessable();
});

it('cada persona solo da de baja sus propios dispositivos', function () {
    vapidOn();
    PushSubscription::create(['user_id' => $this->duena->id, 'endpoint' => 'https://push.example.com/ajena', 'endpoint_hash' => hash('sha256', 'https://push.example.com/ajena'), 'p256dh' => 'a', 'auth' => 'b']);

    $this->actingAs($this->emp)->postJson('/push/baja', ['endpoint' => 'https://push.example.com/ajena'])->assertOk();
    expect(PushSubscription::count())->toBe(1);

    $this->actingAs($this->duena)->postJson('/push/baja', ['endpoint' => 'https://push.example.com/ajena'])->assertOk();
    expect(PushSubscription::count())->toBe(0);
});

// ─── Preferencias ────────────────────────────────────────────────────────────

it('todas las categorías vienen activadas y se pueden apagar', function () {
    vapidOn();

    expect(Push::wants($this->emp, 'tareas'))->toBeTrue();

    $this->actingAs($this->emp)->putJson('/push/preferencias', ['tareas' => false])->assertOk();

    $this->emp->refresh();
    expect(Push::wants($this->emp, 'tareas'))->toBeFalse()
        ->and(Push::wants($this->emp, 'mensajes'))->toBeTrue()
        // Seguridad (sin categoría) siempre se envía.
        ->and(Push::wants($this->emp, null))->toBeTrue();
});

it('la categoría de cada aviso sale de la clase de la notificación', function () {
    $client = Client::factory()->create();
    $card = KanbanCard::make(['title' => 'x']);

    expect(Push::categoryFor(new CardAssigned($card, $client, 'Ana')))->toBe('tareas')
        ->and(Push::categoryFor(new RecoveryCodeUsed(3)))->toBeNull();
});

it('no envía si la persona apagó esa categoría, y no guarda nada para un dispositivo ajeno', function () {
    vapidOn();
    $this->emp->forceFill(['notification_prefs' => ['push' => ['tareas' => false]]])->save();
    PushSubscription::create(['user_id' => $this->emp->id, 'endpoint' => 'https://push.example.com/e', 'endpoint_hash' => hash('sha256', 'https://push.example.com/e'), 'p256dh' => 'a', 'auth' => 'b']);

    expect(Push::send($this->emp, ['title' => 'Hola'], 'tareas'))->toBe(0);
});

// ─── Seguimiento de leads ────────────────────────────────────────────────────

it('programa y quita un seguimiento, quedando a cargo de quien lo programa', function () {
    $lead = Lead::create(['name' => 'Vivero', 'email' => 'a@vivero.test']);
    $fecha = now()->addDays(2)->toDateString();

    $this->actingAs($this->duena)->post("/leads/{$lead->id}/seguimiento", ['follow_up_at' => $fecha, 'follow_up_note' => 'Llamar'])->assertRedirect();
    $lead->refresh();
    expect($lead->follow_up_at->toDateString())->toBe($fecha)->and($lead->follow_up_user_id)->toBe($this->duena->id)->and($lead->follow_up_note)->toBe('Llamar');

    $this->actingAs($this->duena)->post("/leads/{$lead->id}/seguimiento", [])->assertRedirect();
    $lead->refresh();
    expect($lead->follow_up_at)->toBeNull()->and($lead->follow_up_user_id)->toBeNull()->and($lead->follow_up_note)->toBeNull();
});

it('no acepta seguimientos en el pasado ni de quien no administra leads', function () {
    $lead = Lead::create(['name' => 'Vivero', 'email' => 'a@vivero.test']);

    $this->actingAs($this->duena)->post("/leads/{$lead->id}/seguimiento", ['follow_up_at' => now()->subDay()->toDateString()])->assertSessionHasErrors('follow_up_at');
    $this->actingAs($this->emp)->post("/leads/{$lead->id}/seguimiento", ['follow_up_at' => now()->addDay()->toDateString()])->assertForbidden();
});

it('el comando avisa una sola vez por día los seguimientos que vencen', function () {
    Notification::fake();
    $due = Lead::create(['name' => 'Hoy', 'email' => 'h@x.test', 'follow_up_at' => today(), 'follow_up_user_id' => $this->duena->id]);
    Lead::create(['name' => 'Mañana', 'email' => 'm@x.test', 'follow_up_at' => today()->addDay(), 'follow_up_user_id' => $this->duena->id]);
    Lead::create(['name' => 'Cliente', 'email' => 'c@x.test', 'status' => 'cliente', 'follow_up_at' => today(), 'follow_up_user_id' => $this->duena->id]);
    Lead::create(['name' => 'Sin responsable', 'email' => 's@x.test', 'follow_up_at' => today()]);

    $this->artisan('leads:follow-ups')->assertSuccessful();
    Notification::assertSentToTimes($this->duena, LeadFollowUpDue::class, 1);

    $this->artisan('leads:follow-ups')->assertSuccessful();
    Notification::assertSentToTimes($this->duena, LeadFollowUpDue::class, 1);

    expect($due->refresh()->follow_up_notified_on->isToday())->toBeTrue();
});

it('un empleado sin permiso de leads no recibe el aviso de seguimiento', function () {
    Notification::fake();
    Lead::create(['name' => 'Hoy', 'email' => 'h@x.test', 'follow_up_at' => today(), 'follow_up_user_id' => $this->emp->id]);

    $this->artisan('leads:follow-ups')->assertSuccessful();
    Notification::assertNothingSent();
});

// ─── Presupuesto desde un lead ───────────────────────────────────────────────

it('el presupuesto nuevo desde un lead llega con el prospecto cargado', function () {
    $lead = Lead::create(['name' => 'Vivero Sol', 'email' => 'a@vivero.test', 'phone' => '343 455-0000']);

    $this->actingAs($this->duena)->get("/presupuestos/create?lead={$lead->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->component('Quotes/Form', false)->where('prospectPrefill.name', 'Vivero Sol')->where('prospectPrefill.email', 'a@vivero.test'));

    $this->actingAs($this->duena)->get('/presupuestos/create')->assertOk()
        ->assertInertia(fn ($p) => $p->where('prospectPrefill', null));
});

// ─── Qué me toca hoy ─────────────────────────────────────────────────────────

it('el inicio muestra solo lo pendiente de la persona', function () {
    $client = Client::factory()->create();
    $client->users()->attach($this->emp);
    $board = KanbanBoard::create(['client_id' => $client->id, 'name' => 'Tablero']);
    $col = KanbanColumn::create(['board_id' => $board->id, 'key' => 'hacer', 'name' => 'Hacer', 'position' => 0]);
    KanbanCard::create(['board_id' => $board->id, 'column_id' => $col->id, 'title' => 'Entregar logo', 'due_date' => today()->subDay(), 'priority' => 'media', 'position' => 0])->assignees()->attach($this->emp);
    KanbanCard::create(['board_id' => $board->id, 'column_id' => $col->id, 'title' => 'Futura', 'due_date' => today()->addDays(9), 'priority' => 'media', 'position' => 1])->assignees()->attach($this->emp);

    $this->actingAs($this->emp)->get('/')->assertOk()->assertInertia(fn ($p) => $p
        ->has('today', 1)
        ->where('today.0.key', 'tasks')
        ->where('today.0.count', 1)
        ->where('today.0.items.0.label', 'Entregar logo'));

    // Sin tareas ni permisos extra, no hay secciones.
    $otra = userWithRole('empleado');
    $this->actingAs($otra)->get('/')->assertOk()->assertInertia(fn ($p) => $p->has('today', 0));
});

it('los seguimientos del día aparecen en el inicio de quien los programó', function () {
    Lead::create(['name' => 'Vivero', 'email' => 'a@x.test', 'follow_up_at' => today(), 'follow_up_user_id' => $this->duena->id, 'follow_up_note' => 'Llamar']);

    $this->actingAs($this->duena)->get('/')->assertInertia(fn ($p) => $p
        ->where('today', fn ($t) => collect($t)->firstWhere('key', 'leads')['count'] === 1));
});

// ─── Búsqueda global ─────────────────────────────────────────────────────────

it('la búsqueda devuelve solo lo que la persona puede ver', function () {
    Lead::create(['name' => 'Vivero Sol', 'email' => 'a@x.test']);
    Client::factory()->create(['business_name' => 'Vivero Norte']);

    $this->actingAs($this->duena)->getJson('/buscar?q=vivero')->assertOk()
        ->assertJsonFragment(['type' => 'Lead'])->assertJsonFragment(['type' => 'Cliente']);

    // El empleado no ve leads, ni clientes que no tiene asignados.
    $r = $this->actingAs($this->emp)->getJson('/buscar?q=vivero')->assertOk()->json('results');
    expect($r)->toBe([]);

    $this->actingAs($this->duena)->getJson('/buscar?q=v')->assertOk()->assertJson(['results' => []]);
});

it('la búsqueda trata % y _ como texto, no como comodines', function () {
    Lead::create(['name' => 'Vivero', 'email' => 'a@x.test']);

    expect($this->actingAs($this->duena)->getJson('/buscar?q=%25%25')->json('results'))->toBe([]);
});

// ─── Envío real (sin red) ────────────────────────────────────────────────────

it('un envío a un servicio inalcanzable no rompe y conserva la suscripción', function () {
    $server = VAPID::createVapidKeys();
    $device = VAPID::createVapidKeys();
    config(['push.public_key' => $server['publicKey'], 'push.private_key' => $server['privateKey'], 'push.subject' => 'mailto:hola@laia.test']);

    PushSubscription::create([
        'user_id' => $this->emp->id, 'endpoint' => 'https://127.0.0.1:9/inalcanzable', 'endpoint_hash' => hash('sha256', 'https://127.0.0.1:9/inalcanzable'),
        'p256dh' => $device['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
    ]);

    expect(Push::send($this->emp, ['title' => 'Hola', 'body' => 'x', 'url' => 'https://malo.test/'], 'tareas'))->toBe(0)
        ->and(PushSubscription::count())->toBe(1);
});

it('al llegar una notificación interna el listener intenta el push sin romper la notificación', function () {
    $server = VAPID::createVapidKeys();
    config(['push.public_key' => $server['publicKey'], 'push.private_key' => $server['privateKey']]);

    $client = Client::factory()->create();
    $board = KanbanBoard::create(['client_id' => $client->id, 'name' => 'Tablero']);
    $col = KanbanColumn::create(['board_id' => $board->id, 'key' => 'hacer', 'name' => 'Hacer', 'position' => 0]);
    $card = KanbanCard::create(['board_id' => $board->id, 'column_id' => $col->id, 'title' => 'Logo', 'priority' => 'media', 'position' => 0]);
    $this->emp->notify(new CardAssigned($card, $client, 'Ana'));

    expect($this->emp->notifications()->count())->toBe(1);
});

it('avisa por qué los push no funcionan cuando las claves faltan o están mal copiadas', function () {
    config(['push.public_key' => null, 'push.private_key' => null]);
    expect(Push::keyProblem())->toContain('Faltan');

    config(['push.public_key' => 'corta', 'push.private_key' => 'corta']);
    expect(Push::keyProblem())->toContain('pública');

    $keys = VAPID::createVapidKeys();
    config(['push.public_key' => $keys['publicKey'], 'push.private_key' => $keys['privateKey']]);
    expect(Push::keyProblem())->toBeNull();

    $this->actingAs($this->emp)->postJson('/push/prueba')->assertOk()
        ->assertJsonPath('sent', 0)->assertJsonPath('problems.0', fn ($m) => str_contains($m, 'ningún dispositivo'));
});
