<?php

use App\Models\Client;
use App\Models\ClientLink;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->dir = userWithRole('dueno');
    $this->emp = userWithRole('empleado');
    $this->client = Client::factory()->create();
    $this->client->users()->attach($this->emp->id);
});

it('agrega, edita y quita links de Drive y queda auditado', function () {
    $this->actingAs($this->dir)->post("/clientes/{$this->client->id}/enlaces", [
        'category' => 'carpeta', 'label' => 'Contenido 2026', 'url' => 'https://drive.google.com/drive/folders/abc123', 'note' => 'Solo lectura',
    ])->assertRedirect();
    $link = ClientLink::firstOrFail();
    expect($link->client_id)->toBe($this->client->id);

    $this->actingAs($this->dir)->put("/clientes/{$this->client->id}/enlaces/{$link->id}", ['category' => 'logo', 'label' => 'Logo principal', 'url' => 'https://drive.google.com/file/d/x/view'])->assertRedirect();
    expect($link->fresh()->label)->toBe('Logo principal');

    $this->actingAs($this->dir)->delete("/clientes/{$this->client->id}/enlaces/{$link->id}")->assertRedirect();
    expect(ClientLink::count())->toBe(0);
    expect(Activity::where('log_name', 'clients')->where('description', 'like', 'Link%')->count())->toBe(3);
});

it('solo acepta https de Drive/Docs/Fonts/Canva/Figma/Dropbox; la tipografía puede ir sin link', function () {
    $post = fn (array $d) => $this->actingAs($this->dir)->post("/clientes/{$this->client->id}/enlaces", $d + ['category' => 'carpeta', 'label' => 'X']);

    $post(['url' => 'http://drive.google.com/x'])->assertSessionHasErrors('url');
    $post(['url' => 'https://evil.example.com/drive.google.com'])->assertSessionHasErrors('url');
    $post(['url' => 'https://drive.google.com.evil.com/x'])->assertSessionHasErrors('url');
    $post(['url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
    $post([])->assertSessionHasErrors('url');
    $post(['url' => 'https://docs.google.com/document/d/1'])->assertSessionHasNoErrors();
    $post(['category' => 'tipografia', 'label' => 'Montserrat', 'note' => 'Títulos'])->assertSessionHasNoErrors();
    expect(ClientLink::count())->toBe(2);
});

it('el empleado asignado ve los links; uno ajeno, no; sin permiso de subir no edita', function () {
    $this->client->links()->create(['category' => 'carpeta', 'label' => 'Drive', 'url' => 'https://drive.google.com/x']);

    $this->actingAs($this->emp)->get("/clientes/{$this->client->id}")->assertInertia(fn ($p) => $p
        ->where('assets.canEdit', true)->has('assets.links', 1));

    $otro = userWithRole('empleado');
    $this->actingAs($otro)->get("/clientes/{$this->client->id}")->assertForbidden();
    $this->actingAs($otro)->post("/clientes/{$this->client->id}/enlaces", ['category' => 'carpeta', 'label' => 'X', 'url' => 'https://drive.google.com/x'])->assertForbidden();

    $lector = User::factory()->create();
    $lector->givePermissionTo(['clients.view_all', 'content.view']);
    $this->actingAs($lector)->get("/clientes/{$this->client->id}")->assertInertia(fn ($p) => $p->where('assets.canEdit', false)->has('assets.links', 1));
    $this->actingAs($lector)->post("/clientes/{$this->client->id}/enlaces", ['category' => 'carpeta', 'label' => 'X', 'url' => 'https://drive.google.com/x'])->assertForbidden();

    $sin = User::factory()->create();
    $sin->givePermissionTo('clients.view_all');
    $this->actingAs($sin)->get("/clientes/{$this->client->id}")->assertInertia(fn ($p) => $p->where('assets', null));
});

it('no se puede tocar el link de otro cliente cambiando el id en la URL', function () {
    $otroCliente = Client::factory()->create();
    $link = $otroCliente->links()->create(['category' => 'carpeta', 'label' => 'Ajeno', 'url' => 'https://drive.google.com/x']);

    $this->actingAs($this->dir)->delete("/clientes/{$this->client->id}/enlaces/{$link->id}")->assertNotFound();
    $this->actingAs($this->dir)->put("/clientes/{$this->client->id}/enlaces/{$link->id}", ['category' => 'carpeta', 'label' => 'Hack', 'url' => 'https://drive.google.com/y'])->assertNotFound();
    expect($link->fresh()->label)->toBe('Ajeno');
});

it('guarda el kit de marca con colores HEX válidos y lo devuelve en la ficha', function () {
    $this->actingAs($this->dir)->put("/clientes/{$this->client->id}/marca", [
        'colors' => [['name' => 'Azul', 'hex' => '#1a2b5f'], ['name' => '', 'hex' => '#fff']], 'tone' => 'Cercano', 'hashtags' => '#vivero',
    ])->assertRedirect();

    $this->actingAs($this->dir)->get("/clientes/{$this->client->id}")->assertInertia(fn ($p) => $p
        ->where('assets.brand.colors.0.hex', '#1A2B5F')->where('assets.brand.tone', 'Cercano')->has('assets.brand.colors', 2));

    $this->actingAs($this->dir)->put("/clientes/{$this->client->id}/marca", ['colors' => [['name' => 'Mal', 'hex' => 'rojo']]])->assertSessionHasErrors('colors.0.hex');
    $this->actingAs($this->emp)->put("/clientes/{$this->client->id}/marca", ['colors' => []])->assertRedirect(); // empleado asignado: content.upload por rol
    $this->actingAs(userWithRole('empleado'))->put("/clientes/{$this->client->id}/marca", ['colors' => []])->assertForbidden();
});

it('al borrar el cliente definitivamente se van sus links', function () {
    $this->client->links()->create(['category' => 'carpeta', 'label' => 'D', 'url' => 'https://drive.google.com/x']);
    $this->client->forceDelete();
    expect(ClientLink::count())->toBe(0);
});
