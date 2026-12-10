<?php

use App\Events\ConversationChanged;
use App\Events\MessageReacted;
use App\Events\MessageSent;
use App\Events\UserTyping;
use App\Http\Middleware\ApplyViewAs;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// Usa los helpers de MessagingTest.php (msgDirect, msgSend, msgClient, msgThread, MSG_API).

function msgGroup($test, User $as, array $users, string $name = 'Diseño')
{
    return $test->actingAs($as)->postJson(MSG_API.'/grupos', ['name' => $name, 'user_ids' => collect($users)->pluck('id')->all()]);
}

function msgUpload($test, User $as, int $conversation, array $files, string $body = '', array $extra = [])
{
    return $test->actingAs($as)->post(MSG_API."/conversaciones/{$conversation}/mensajes", ['body' => $body, 'attachments' => $files] + $extra, ['Accept' => 'application/json']);
}

beforeEach(function () {
    Storage::fake('local');
    $this->duena = userWithRole('dueno', ['name' => 'Lucía Ferrero']);
    $this->admin = userWithRole('sysadmin', ['name' => 'Admin Sys']);
    $this->camila = userWithRole('empleado', ['name' => 'Camila Sosa']);
    $this->tomas = userWithRole('empleado', ['name' => 'Tomás Aguirre']);
});

describe('grupos', function () {
    it('crea un grupo que solo ven sus miembros (ni el sysadmin)', function () {
        Event::fake([ConversationChanged::class]);
        $id = msgGroup($this, $this->camila, [$this->duena])->assertCreated()
            ->assertJsonPath('conversation.type', 'group')->assertJsonPath('conversation.title', 'Diseño')
            ->assertJsonPath('conversation.can_manage', true)->assertJsonCount(2, 'conversation.members')
            ->json('conversation.id');
        Event::assertDispatchedTimes(ConversationChanged::class, 2);

        $msg = msgSend($this, $this->camila, $id, 'Solo para el grupo')->assertCreated()->json('message.id');

        $this->actingAs($this->duena)->getJson(MSG_API."/conversaciones/{$id}")->assertOk()->assertJsonPath('conversation.can_manage', false);
        $this->actingAs($this->duena)->getJson(MSG_API.'/conversaciones')->assertJsonCount(1, 'conversations')->assertJsonPath('conversations.0.unread', 1);

        foreach ([$this->tomas, $this->admin] as $intruso) {
            $this->actingAs($intruso)->getJson(MSG_API.'/conversaciones')->assertJsonCount(0, 'conversations');
            $this->actingAs($intruso)->getJson(MSG_API."/conversaciones/{$id}")->assertForbidden();
            msgSend($this, $intruso, $id, 'x')->assertForbidden();
            $this->actingAs($intruso)->postJson(MSG_API."/conversaciones/{$id}/leer")->assertForbidden();
            $this->actingAs($intruso)->postJson(MSG_API."/conversaciones/{$id}/escribiendo")->assertForbidden();
            $this->actingAs($intruso)->putJson(MSG_API."/mensajes/{$msg}/reaccion", ['reaction' => 'like'])->assertForbidden();
            $this->actingAs($intruso)->putJson(MSG_API."/grupos/{$id}", ['name' => 'Tomado'])->assertForbidden();
            $this->actingAs($intruso)->postJson(MSG_API."/grupos/{$id}/miembros", ['user_ids' => [$intruso->id]])->assertForbidden();
            $this->actingAs($intruso)->deleteJson(MSG_API."/grupos/{$id}/miembros/{$this->duena->id}")->assertForbidden();
            $this->actingAs($intruso)->postJson(MSG_API."/grupos/{$id}/salir")->assertForbidden();
        }
        expect(Conversation::find($id)->participants()->count())->toBe(2)->and(Message::count())->toBe(1);
    });

    it('valida nombre y miembros (activos y con permiso)', function () {
        $baja = userWithRole('empleado', ['is_active' => false]);

        msgGroup($this, $this->camila, [$this->duena], '   ')->assertUnprocessable()->assertJsonValidationErrors('name');
        msgGroup($this, $this->camila, [])->assertUnprocessable()->assertJsonValidationErrors('user_ids');
        msgGroup($this, $this->camila, [$baja])->assertUnprocessable()->assertJsonValidationErrors('user_ids');
        msgGroup($this, $this->camila, [$this->camila])->assertUnprocessable();

        Role::findByName('empleado')->revokePermissionTo('messages.use');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        msgGroup($this, $this->duena->fresh(), [$this->tomas])->assertUnprocessable();
        msgGroup($this, $this->camila->fresh(), [$this->duena])->assertForbidden();

        expect(Conversation::count())->toBe(0);
    });

    it('solo quien administra renombra, agrega y saca; quien entra ve el historial sin pendientes', function () {
        $id = msgGroup($this, $this->camila, [$this->duena])->json('conversation.id');
        msgSend($this, $this->camila, $id, 'Historia previa');

        $this->actingAs($this->duena)->putJson(MSG_API."/grupos/{$id}", ['name' => 'Otro'])->assertForbidden();
        $this->actingAs($this->duena)->postJson(MSG_API."/grupos/{$id}/miembros", ['user_ids' => [$this->tomas->id]])->assertForbidden();
        $this->actingAs($this->duena)->deleteJson(MSG_API."/grupos/{$id}/miembros/{$this->camila->id}")->assertForbidden();

        $this->actingAs($this->camila)->putJson(MSG_API."/grupos/{$id}", ['name' => 'Campaña'])->assertOk()->assertJsonPath('conversation.title', 'Campaña');
        $this->actingAs($this->camila)->postJson(MSG_API."/grupos/{$id}/miembros", ['user_ids' => [$this->tomas->id]])->assertOk()->assertJsonCount(3, 'conversation.members');

        $this->actingAs($this->tomas)->getJson(MSG_API."/conversaciones/{$id}")->assertOk()
            ->assertJsonPath('messages.0.body', 'Historia previa')->assertJsonPath('conversation.unread', 0);
    });

    it('quien es sacado pierde todo el acceso y el canal cambia de nombre', function () {
        $id = msgGroup($this, $this->camila, [$this->duena, $this->tomas])->json('conversation.id');
        $propio = msgSend($this, $this->tomas, $id, 'Mío')->json('message.id');
        $file = msgUpload($this, $this->camila, $id, [UploadedFile::fake()->image('a.jpg')])->json('message.attachments.0.url');
        $this->actingAs($this->tomas)->get($file)->assertOk();

        $this->actingAs($this->camila)->deleteJson(MSG_API."/grupos/{$id}/miembros/{$this->tomas->id}")->assertOk();

        $this->actingAs($this->tomas)->getJson(MSG_API."/conversaciones/{$id}")->assertForbidden();
        $this->actingAs($this->tomas)->get($file)->assertForbidden();
        $this->actingAs($this->tomas)->putJson(MSG_API."/mensajes/{$propio}", ['body' => 'x'])->assertForbidden();
        $this->actingAs($this->tomas)->deleteJson(MSG_API."/mensajes/{$propio}")->assertForbidden();
        $this->actingAs($this->tomas)->putJson(MSG_API."/mensajes/{$propio}/reaccion", ['reaction' => 'like'])->assertForbidden();
        $this->actingAs($this->tomas)->postJson(MSG_API."/conversaciones/{$id}/leer")->assertForbidden();
        $this->actingAs($this->tomas)->getJson(MSG_API.'/conversaciones')->assertJsonCount(0, 'conversations');

        Event::fake([MessageSent::class]);
        msgSend($this, $this->camila, $id, 'Ya sin Tomás')->assertCreated();
        Event::assertDispatched(MessageSent::class, fn (MessageSent $e) => $e->broadcastOn()[0]->name === "private-conversations.{$id}.v1");
    });

    it('si quien administra se va, hereda el miembro más antiguo; si se van todos se borra con sus archivos', function () {
        $id = msgGroup($this, $this->camila, [$this->duena])->json('conversation.id');
        $this->actingAs($this->camila)->postJson(MSG_API."/grupos/{$id}/miembros", ['user_ids' => [$this->tomas->id]]);
        msgUpload($this, $this->camila, $id, [UploadedFile::fake()->image('a.png')])->assertCreated();
        $path = MessageAttachment::firstOrFail()->path;

        $this->actingAs($this->camila)->postJson(MSG_API."/grupos/{$id}/salir")->assertOk();

        expect(Conversation::find($id)->owner_id)->toBe($this->duena->id);
        $this->actingAs($this->duena)->putJson(MSG_API."/grupos/{$id}", ['name' => 'Heredado'])->assertOk();

        $this->actingAs($this->duena)->postJson(MSG_API."/grupos/{$id}/salir")->assertOk();
        $this->actingAs($this->tomas)->postJson(MSG_API."/grupos/{$id}/salir")->assertOk();

        expect(Conversation::find($id))->toBeNull()->and(Message::withTrashed()->count())->toBe(0)->and(MessageAttachment::count())->toBe(0);
        Storage::disk('local')->assertMissing($path);
    });

    it('si quien administra es dado de baja, administra el siguiente', function () {
        $id = msgGroup($this, $this->camila, [$this->duena, $this->tomas])->json('conversation.id');
        $this->camila->update(['is_active' => false]);

        expect(Conversation::find($id)->adminId())->toBeIn([$this->duena->id, $this->tomas->id]);
    });

    it('las menciones solo alcanzan a los miembros', function () {
        $id = msgGroup($this, $this->camila, [$this->duena])->json('conversation.id');

        msgSend($this, $this->camila, $id, 'Hola', [$this->duena->id, $this->tomas->id])->assertCreated()->assertJsonCount(1, 'message.mentions');

        expect($this->duena->notifications()->count())->toBe(1)->and($this->tomas->notifications()->count())->toBe(0);
    });

    it('los pedidos de grupo no aplican a chats directos ni a hilos', function () {
        $chat = msgDirect($this, $this->camila, $this->duena)->json('conversation.id');
        $hilo = msgThread($this, $this->camila, msgClient([$this->camila]))->json('conversation.id');

        foreach ([$chat, $hilo] as $id) {
            $this->actingAs($this->camila)->putJson(MSG_API."/grupos/{$id}", ['name' => 'x'])->assertForbidden();
            $this->actingAs($this->camila)->postJson(MSG_API."/grupos/{$id}/salir")->assertForbidden();
            $this->actingAs($this->camila)->postJson(MSG_API."/grupos/{$id}/miembros", ['user_ids' => [$this->tomas->id]])->assertForbidden();
        }
    });
});

describe('respuestas', function () {
    beforeEach(function () {
        $this->chat = msgDirect($this, $this->camila, $this->duena)->json('conversation.id');
        $this->original = msgSend($this, $this->duena, $this->chat, 'Dato original')->json('message.id');
    });

    it('cita un mensaje de la misma conversación', function () {
        $this->actingAs($this->camila)->postJson(MSG_API."/conversaciones/{$this->chat}/mensajes", ['body' => 'Respuesta', 'reply_to_id' => $this->original])
            ->assertCreated()->assertJsonPath('message.reply_to.preview', 'Dato original')->assertJsonPath('message.reply_to.author', 'Lucía Ferrero');
    });

    it('no permite citar mensajes de otra conversación, aunque tenga acceso a ella', function () {
        $otra = msgDirect($this, $this->camila, $this->tomas)->json('conversation.id');
        $ajeno = msgSend($this, $this->tomas, $otra, 'De otro chat')->json('message.id');
        $secreto = msgDirect($this, $this->tomas, $this->duena)->json('conversation.id');
        $oculto = msgSend($this, $this->tomas, $secreto, 'Secreto')->json('message.id');

        foreach ([$ajeno, $oculto, 99999] as $id) {
            $this->actingAs($this->camila)->postJson(MSG_API."/conversaciones/{$this->chat}/mensajes", ['body' => 'x', 'reply_to_id' => $id])
                ->assertUnprocessable()->assertJsonValidationErrors('reply_to_id')->assertDontSee('Secreto');
        }
        expect(Message::where('body', 'x')->count())->toBe(0);
    });

    it('la cita de un mensaje eliminado no entrega su contenido', function () {
        $this->actingAs($this->camila)->postJson(MSG_API."/conversaciones/{$this->chat}/mensajes", ['body' => 'Respuesta', 'reply_to_id' => $this->original]);
        $this->actingAs($this->duena)->deleteJson(MSG_API."/mensajes/{$this->original}")->assertOk();

        $this->actingAs($this->camila)->getJson(MSG_API."/conversaciones/{$this->chat}")
            ->assertJsonPath('messages.1.reply_to.deleted', true)->assertJsonPath('messages.1.reply_to.preview', null)
            ->assertDontSee('Dato original');
        $this->actingAs($this->camila)->postJson(MSG_API."/conversaciones/{$this->chat}/mensajes", ['body' => 'x', 'reply_to_id' => $this->original])->assertUnprocessable();
    });
});

describe('reacciones', function () {
    beforeEach(function () {
        $this->chat = msgDirect($this, $this->camila, $this->duena)->json('conversation.id');
        $this->mensaje = msgSend($this, $this->duena, $this->chat, 'Hola')->json('message.id');
        $this->react = fn (User $u, ?string $r) => $this->actingAs($u)->putJson(MSG_API."/mensajes/{$this->mensaje}/reaccion", ['reaction' => $r]);
    });

    it('una por persona: se reemplaza, se quita y se difunde', function () {
        Event::fake([MessageReacted::class]);

        ($this->react)($this->camila, 'like')->assertOk()->assertJsonPath('reactions.0.key', 'like');
        ($this->react)($this->camila, 'love')->assertOk()->assertJsonCount(1, 'reactions')->assertJsonPath('reactions.0.key', 'love');
        ($this->react)($this->duena, 'love')->assertOk()->assertJsonCount(2, 'reactions.0.users');
        $this->actingAs($this->camila)->getJson(MSG_API."/conversaciones/{$this->chat}")->assertJsonPath('messages.0.reactions.0.key', 'love');
        ($this->react)($this->camila, null)->assertOk()->assertJsonCount(1, 'reactions.0.users');

        Event::assertDispatched(MessageReacted::class, fn (MessageReacted $e) => $e->broadcastOn()[0]->name === "private-conversations.{$this->chat}");
    });

    it('rechaza valores fuera del conjunto, ajenos y mensajes eliminados', function () {
        ($this->react)($this->camila, 'poop')->assertUnprocessable();
        $this->actingAs($this->camila)->putJson(MSG_API."/mensajes/{$this->mensaje}/reaccion", [])->assertUnprocessable();
        ($this->react)($this->tomas, 'like')->assertForbidden();
        ($this->react)($this->admin, 'like')->assertForbidden();

        $this->actingAs($this->duena)->deleteJson(MSG_API."/mensajes/{$this->mensaje}");
        ($this->react)($this->camila, 'like')->assertNotFound();
    });
});

describe('adjuntos', function () {
    beforeEach(fn () => $this->chat = msgDirect($this, $this->camila, $this->duena)->json('conversation.id'));

    it('guarda en privado, re-codifica la foto y la entrega solo a quien tiene acceso', function () {
        $res = msgUpload($this, $this->camila, $this->chat, [UploadedFile::fake()->image('vacaciones.jpg', 4000, 1000), pdfUpload('informe.pdf')])
            ->assertCreated()->assertJsonPath('message.body', '')->assertJsonCount(2, 'message.attachments')
            ->assertJsonPath('message.attachments.0.is_image', true)->assertJsonPath('message.attachments.0.width', 2560)
            ->assertJsonPath('message.attachments.1.name', 'informe.pdf');
        [$img, $pdf] = MessageAttachment::orderBy('id')->get()->all();
        Storage::disk('local')->assertExists([$img->path, $pdf->path]);
        expect($img->path)->toStartWith("mensajes/{$this->chat}/")->not->toContain('vacaciones');

        $url = $res->json('message.attachments.0.url');
        $ok = $this->actingAs($this->duena)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'image/jpeg');
        expect($ok->headers->get('Content-Disposition'))->toStartWith('inline');
        expect($this->actingAs($this->duena)->get($url.'?descargar=1')->headers->get('Content-Disposition'))->toStartWith('attachment');

        $doc = $this->actingAs($this->duena)->get($res->json('message.attachments.1.url'))->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        expect($doc->headers->get('Content-Disposition'))->toStartWith('attachment');

        foreach ([$this->tomas, $this->admin] as $intruso) {
            $this->actingAs($intruso)->get($url)->assertForbidden();
        }
        auth()->logout();
        $this->getJson($url)->assertUnauthorized();

        $this->actingAs($this->duena)->getJson(MSG_API.'/conversaciones')->assertJsonPath('conversations.0.last.preview', 'Fotos');
    });

    it('rechaza por contenido: svg, html, ejecutables y extensiones disfrazadas', function (string $name, string $content) {
        msgUpload($this, $this->camila, $this->chat, [UploadedFile::fake()->createWithContent($name, $content)], 'x')
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');

        expect(Message::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'svg' => ['a.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>'],
        'svg como jpg' => ['a.jpg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'],
        'html' => ['a.html', '<!DOCTYPE html><html><script>alert(1)</script></html>'],
        'html como txt' => ['a.txt', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>'],
        'texto como pdf' => ['a.pdf', 'no soy un pdf'],
        'php' => ['a.php', '<?php echo 1;'],
    ]);

    it('limita tamaño y cantidad, y no guarda nada si uno falla', function () {
        msgUpload($this, $this->camila, $this->chat, [UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
        msgUpload($this, $this->camila, $this->chat, array_map(fn ($i) => pdfUpload("{$i}.pdf"), range(1, 6)))
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');
        msgUpload($this, $this->camila, $this->chat, [pdfUpload(), UploadedFile::fake()->createWithContent('b.svg', '<svg/>')])->assertUnprocessable();

        expect(Message::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('quien no tiene acceso no puede subir nada', function () {
        msgUpload($this, $this->tomas, $this->chat, [pdfUpload()])->assertForbidden();

        expect(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('al eliminar el mensaje el archivo se borra y deja de ser accesible', function () {
        $res = msgUpload($this, $this->camila, $this->chat, [pdfUpload()], 'Va el archivo');
        $path = MessageAttachment::firstOrFail()->path;
        $url = $res->json('message.attachments.0.url');

        $this->actingAs($this->camila)->deleteJson(MSG_API.'/mensajes/'.$res->json('message.id'))->assertOk();

        $this->actingAs($this->duena)->get($url)->assertNotFound();
        Storage::disk('local')->assertMissing($path);
        $this->actingAs($this->duena)->getJson(MSG_API."/conversaciones/{$this->chat}")->assertJsonPath('messages.0.attachments', []);
    });

    it('un mensaje con archivo se puede editar dejando el texto vacío, uno sin archivo no', function () {
        $con = msgUpload($this, $this->camila, $this->chat, [pdfUpload()], 'texto')->json('message.id');
        $sin = msgSend($this, $this->camila, $this->chat, 'texto')->json('message.id');

        $this->actingAs($this->camila)->putJson(MSG_API."/mensajes/{$con}", ['body' => ''])->assertOk();
        $this->actingAs($this->camila)->putJson(MSG_API."/mensajes/{$sin}", ['body' => ''])->assertUnprocessable();
    });

    it('los hilos de clientes también aceptan adjuntos con la misma regla de acceso', function () {
        $hilo = msgThread($this, $this->camila, msgClient([$this->camila]))->json('conversation.id');
        $url = msgUpload($this, $this->camila, $hilo, [pdfUpload()])->assertCreated()->json('message.attachments.0.url');

        $this->actingAs($this->duena)->get($url)->assertOk();
        $this->actingAs($this->tomas)->get($url)->assertForbidden();
    });

    it('la auditoría no guarda los nombres de los archivos', function () {
        expect(Audit::sanitize(['attachments' => ['x']])['attachments'])->toBe('••••');
    });
});

describe('escribiendo y límites', function () {
    beforeEach(fn () => $this->chat = msgDirect($this, $this->camila, $this->duena)->json('conversation.id'));

    it('difunde quién escribe, sin contenido', function () {
        Event::fake([UserTyping::class]);

        $this->actingAs($this->camila)->postJson(MSG_API."/conversaciones/{$this->chat}/escribiendo")->assertOk();

        Event::assertDispatched(UserTyping::class, fn (UserTyping $e) => $e->broadcastWith() === ['user' => ['id' => $this->camila->id, 'name' => 'Camila Sosa']]
            && $e->broadcastOn()[0]->name === "private-conversations.{$this->chat}");
    });

    it('cada acción tiene su propio contador', function () {
        foreach (range(1, 40) as $i) {
            $this->actingAs($this->camila)->postJson(MSG_API."/conversaciones/{$this->chat}/escribiendo")->assertOk();
        }
        $this->actingAs($this->camila)->postJson(MSG_API."/conversaciones/{$this->chat}/escribiendo")->assertStatus(429);

        msgSend($this, $this->camila, $this->chat)->assertCreated();
    });
});

describe('«Ver como»', function () {
    it('no deja leer chats privados ni grupos de la persona mirada', function () {
        $chat = msgDirect($this, $this->camila, $this->duena)->json('conversation.id');
        $group = msgGroup($this, $this->camila, [$this->duena])->json('conversation.id');
        msgSend($this, $this->camila, $chat, 'Privado');

        $this->actingAs($this->admin)->withCookie(ApplyViewAs::COOKIE, "{$this->admin->id}:{$this->camila->id}");

        foreach ([$chat, $group] as $id) {
            $this->getJson(MSG_API."/conversaciones/{$id}")->assertForbidden();
        }
        $this->withCredentials()->getJson(MSG_API.'/conversaciones')->assertJsonCount(0, 'conversations');
    });
});

describe('canal de grupo', function () {
    it('solo autoriza el canal vigente y solo a los miembros', function () {
        $id = msgGroup($this, $this->camila, [$this->duena, $this->tomas])->json('conversation.id');
        $chat = Conversation::findOrFail($id);
        // El sacar a alguien se hace antes de pasar a Reverb (que intentaría difundir de verdad).
        $enableReverb = fn () => tap(config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']), fn () => require base_path('routes/channels.php'));
        $enableReverb();
        $auth = fn (User $as, string $channel) => $this->actingAs($as)->postJson('/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1234.5678']);

        $auth($this->tomas, "private-conversations.{$id}")->assertOk();
        $auth($this->admin, "private-conversations.{$id}")->assertForbidden();

        $chat->participants()->detach($this->tomas->id);
        $chat->increment('channel_version');

        $auth($this->tomas, "private-conversations.{$id}")->assertForbidden();
        $auth($this->tomas, "private-conversations.{$id}.v1")->assertForbidden();
        $auth($this->duena, "private-conversations.{$id}")->assertForbidden();
        $auth($this->duena, "private-conversations.{$id}.v1")->assertOk();
    });
});
