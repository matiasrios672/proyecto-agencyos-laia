<?php

use App\Models\Client;
use App\Models\ContentGrid;
use App\Models\KanbanCard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    $this->duena = userWithRole('dueno');
    $this->empleado = userWithRole('empleado');
    $this->ajeno = userWithRole('empleado');
    $this->client = Client::factory()->create(['business_name' => 'Vivero Los Aromos', 'trade_name' => null]);
    $this->client->users()->attach($this->empleado);
});

/** Imagen real generada con GD (jpg, png o webp). */
function imageUpload(int $w = 900, int $h = 600, string $name = 'logo.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name, $w, $h);
}

function uploadPhoto($test, $user, ?UploadedFile $file = null)
{
    return $test->actingAs($user)->post("/clientes/{$test->client->id}/foto", ['photo' => $file ?? imageUpload()]);
}

describe('foto del cliente', function () {
    it('se guarda privada, recortada en un cuadrado de 512 y en WebP', function (string $name) {
        uploadPhoto($this, $this->duena, imageUpload(1200, 800, $name))->assertRedirect()->assertSessionHasNoErrors();

        $path = $this->client->fresh()->photo_path;
        expect($path)->toStartWith("client-photos/{$this->client->id}/")->toEndWith('.webp');
        Storage::disk('local')->assertExists($path);
        [$w, $h, $type] = getimagesizefromstring(Storage::disk('local')->get($path));
        expect([$w, $h, $type])->toBe([512, 512, IMAGETYPE_WEBP]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'clients', 'description' => 'Foto del cliente actualizada']);
    })->with(['logo.jpg', 'logo.png', 'logo.webp']);

    it('no agranda una imagen chica', function () {
        uploadPhoto($this, $this->duena, imageUpload(100, 80));

        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($this->client->fresh()->photo_path));
        expect([$w, $h])->toBe([80, 80]);
    });

    it('al cambiarla borra la anterior y cambia la URL; al quitarla borra el archivo', function () {
        uploadPhoto($this, $this->duena);
        $first = $this->client->fresh();
        uploadPhoto($this, $this->duena);
        $second = $this->client->fresh();

        expect($second->photoUrl())->not->toBe($first->photoUrl());
        Storage::disk('local')->assertMissing($first->photo_path);

        $this->actingAs($this->duena)->delete("/clientes/{$this->client->id}/foto")->assertRedirect();
        expect($this->client->fresh()->photo_path)->toBeNull();
        Storage::disk('local')->assertMissing($second->photo_path);
        $this->actingAs($this->duena)->get("/clientes/{$this->client->id}/foto")->assertNotFound();
    });

    it('la sirve a quien ve el cliente, cacheable solo en el navegador', function () {
        uploadPhoto($this, $this->duena);

        $res = $this->actingAs($this->empleado)->get($this->client->fresh()->photoUrl())->assertOk()
            ->assertHeader('Content-Type', 'image/webp');
        expect($res->headers->get('Cache-Control'))->toContain('private')->toContain('max-age=31536000')->not->toContain('public');
    });

    it('no la ve ni la cambia quien no corresponde', function () {
        uploadPhoto($this, $this->duena);
        $path = $this->client->fresh()->photo_path;
        $url = "/clientes/{$this->client->id}/foto";

        // Un empleado de otro cliente no la ve.
        $this->actingAs($this->ajeno)->get($url)->assertForbidden();
        // El empleado asignado la ve, pero sin permiso de edición no la toca.
        uploadPhoto($this, $this->empleado)->assertForbidden();
        $this->actingAs($this->empleado)->delete($url)->assertForbidden();
        // Con permiso de edición, pero sobre un cliente que no ve, tampoco.
        $this->ajeno->givePermissionTo('clients.edit');
        uploadPhoto($this, $this->ajeno->fresh())->assertForbidden();

        expect($this->client->fresh()->photo_path)->toBe($path);
        auth()->logout();
        $this->get($url)->assertRedirect('/login');
    });

    it('rechaza lo que no es una imagen aceptada', function (Closure $file) {
        uploadPhoto($this, $this->duena, $file())->assertSessionHasErrors('photo');

        expect($this->client->fresh()->photo_path)->toBeNull()
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'svg' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
        'svg disfrazado de png' => [fn () => UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
        'texto con extensión jpg' => [fn () => UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;')],
        'pdf' => [fn () => pdfUpload('foto.pdf')],
        'gif' => [fn () => UploadedFile::fake()->image('foto.gif', 50, 50)],
        'pesa más de 4 MB' => [fn () => UploadedFile::fake()->image('foto.jpg', 50, 50)->size(4097)],
        'png truncado' => [function () {
            $png = UploadedFile::fake()->image('a.png', 200, 200);

            return UploadedFile::fake()->createWithContent('foto.png', substr(file_get_contents($png->getRealPath()), 0, 40));
        }],
        // Archivo mínimo que declara 30000×30000: se rechaza leyendo el encabezado, sin decodificarlo.
        'dimensiones enormes' => [fn () => UploadedFile::fake()->createWithContent('bomba.png', "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 30000, 30000)."\x08\x02\x00\x00\x00".pack('N', 0))],
        'archivo vacío' => [fn () => UploadedFile::fake()->createWithContent('vacio.jpg', '')],
    ]);

    it('aparece en el listado, la ficha y la búsqueda', function () {
        $this->actingAs($this->duena)->get('/clientes')->assertInertia(fn ($p) => $p->where('clients.data.0.photo_url', null));

        uploadPhoto($this, $this->duena);
        $url = $this->client->fresh()->photoUrl();

        $this->actingAs($this->duena)->get('/clientes')->assertInertia(fn ($p) => $p->where('clients.data.0.photo_url', $url));
        $this->actingAs($this->duena)->get("/clientes/{$this->client->id}")->assertInertia(fn ($p) => $p->where('client.photo_url', $url));
        $this->actingAs($this->duena)->getJson('/buscar?q=aromos')->assertJsonPath('results.0.image', $url);
    });
});

describe('resumen de la ficha', function () {
    beforeEach(function () {
        $service = makeService([], $this->client);
        makeInvoice(['service' => $service, 'due_date' => today()->addDays(20)->toDateString(), 'description' => 'Más adelante']);
        makeInvoice(['service' => $service, 'due_date' => today()->addDays(2)->toDateString(), 'description' => 'El próximo']);

        $board = $this->client->ensureBoard();
        $column = $board->columns()->first();
        $card = ['board_id' => $board->id, 'column_id' => $column->id, 'priority' => 'media', 'position' => 0, 'created_by' => $this->duena->id];
        KanbanCard::create($card + ['title' => 'Abierta']);
        KanbanCard::create($card + ['title' => 'Terminada', 'completed_at' => now()]);

        ContentGrid::create([
            'client_id' => $this->client->id, 'month' => today()->startOfMonth(), 'title' => 'Grilla del mes', 'file_path' => 'x.pdf',
            'original_name' => 'x.pdf', 'size' => 10, 'status' => 'borrador', 'uploaded_by' => $this->duena->id,
        ]);
        $this->overview = fn ($user) => $this->actingAs($user)->get("/clientes/{$this->client->id}")->assertOk()->viewData('page')['props']['overview'];
    });

    it('trae el próximo cobro, las tareas sin terminar y las grillas', function () {
        $data = ($this->overview)($this->duena);

        expect($data['next_invoice']['description'])->toBe('El próximo')
            ->and($data['tasks']['total'])->toBe(1)
            ->and($data['tasks']['items'][0]['title'])->toBe('Abierta')
            ->and($data['grids'][0]['title'])->toBe('Grilla del mes');
    });

    it('sin permiso de finanzas no viaja ningún cobro', function () {
        $data = ($this->overview)($this->empleado);

        expect($data['next_invoice'])->toBeNull()->and($data['tasks'])->not->toBeNull();
    });

    it('sin permiso de contenido no viajan tareas ni grillas', function () {
        $this->empleado->syncRoles([]);
        $this->empleado->syncPermissions(['clients.view']);

        $data = ($this->overview)($this->empleado->fresh());

        expect($data)->toBe(['next_invoice' => null, 'tasks' => null, 'grids' => null]);
    });
});

describe('porcentaje del perfil', function () {
    it('cuenta la bóveda solo para quien puede verla y no la nombra al resto', function () {
        $this->client->update(['email' => 'a@x.test', 'phone' => '1', 'contact_name' => 'Ana', 'tax_id' => '30-71458963-2']);
        $props = fn ($user) => $this->actingAs($user)->get("/clientes/{$this->client->id}")->viewData('page')['props'];

        // Falta servicios y bóveda: 6 de 8.
        expect($props($this->duena)['profile_percent'])->toBe(75);

        $this->empleado->syncRoles([]);
        $this->empleado->syncPermissions(['clients.view']);
        $sin = $props($this->empleado->fresh());

        // Sin permiso de bóveda: 6 de 7.
        expect($sin['profile_percent'])->toBe(85)
            ->and(collect($sin['pending_data'])->pluck('key')->all())->toBe(['services']);
    });
});
